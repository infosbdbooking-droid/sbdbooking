<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Customer;
use App\Models\DailyRideAuditLog;
use App\Models\DailyRideBooking;
use App\Models\DailyRideBookingPassenger;
use App\Models\DailyRideDriver;
use App\Models\DailyRidePayment;
use App\Models\DailyRideRoute;
use App\Models\DailyRideRouteStop;
use App\Models\DailyRideSchedule;
use App\Models\DailyRideTrip;
use App\Models\PhysicalVehicle;
use App\Services\DailyRides\ScheduleConflictService;
use App\Services\DailyRides\ScheduleExceptionService;
use App\Services\DailyRides\SeatBookingService;
use App\Services\DailyRides\SeatLayoutService;
use App\Services\DailyRides\TripGenerationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class DailyRideController extends Controller
{
    public function __construct(
        protected TripGenerationService $tripGenerationService,
        protected ScheduleConflictService $conflictService,
        protected SeatBookingService $seatBookingService,
        protected ScheduleExceptionService $exceptionService,
        protected SeatLayoutService $seatLayoutService
    ) {
    }

    private function authorizeAbility(string $ability): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(403, 'Unauthorized.');
        }
        if ($user->roles && strtolower($user->roles->title) === 'admin') {
            return;
        }
        if (!Gate::allows($ability) && !Gate::allows('daily_rides')) {
            abort(403, "Missing permission: {$ability}");
        }
        if ($ability !== 'daily_rides' && !Gate::allows($ability)) {
            abort(403, "Missing permission: {$ability}");
        }
    }

    private function tz(): string
    {
        return config('daily_rides.timezone', 'Asia/Kolkata');
    }

    /**
     * Main Daily Ride Management single-page hub with internal tabs.
     */
    public function index()
    {
        $this->authorizeAbility('daily_rides');

        // Release any expired holds whenever admin opens the Daily Rides hub
        $this->tripGenerationService->releaseExpiredHolds();

        $stats = $this->computeSummaryStats();
        $routes = DailyRideRoute::withCount('stops')->orderBy('route_name')->get();
        $cars = Car::where('status', 1)->orderBy('car_name')->get();
        $vehicles = PhysicalVehicle::with(['car', 'driver', 'seatLayout'])
            ->where('status', 'active')
            ->where('daily_rides_enabled', true)
            ->orderBy('registration_number')
            ->get();
        $drivers = DailyRideDriver::where('status', 'active')->orderBy('name')->get();

        return view('dailyRides.index', compact('stats', 'routes', 'cars', 'vehicles', 'drivers'));
    }

    public function summaryStats()
    {
        $this->authorizeAbility('daily_rides');
        $this->tripGenerationService->releaseExpiredHolds();

        return response()->json([
            'success' => true,
            'stats' => $this->computeSummaryStats(),
        ]);
    }

    private function computeSummaryStats(): array
    {
        $tz = $this->tz();
        $today = Carbon::now($tz)->toDateString();
        $nowTime = Carbon::now($tz)->format('H:i:s');

        $todayTrips = DailyRideTrip::whereDate('journey_date', $today)
            ->where('trip_status', '!=', 'cancelled')
            ->get();

        $upcomingTripsCount = DailyRideTrip::where('trip_status', '!=', 'cancelled')
            ->where(function ($q) use ($today, $nowTime) {
                $q->whereDate('journey_date', '>', $today)
                    ->orWhere(function ($sub) use ($today, $nowTime) {
                        $sub->whereDate('journey_date', $today)
                            ->whereIn('trip_status', ['scheduled', 'ready_for_departure'])
                            ->where('departure_time', '>=', $nowTime);
                    });
            })
            ->count();

        $todayRevenue = (float) DailyRidePayment::whereDate('created_at', Carbon::today())
            ->where('is_refund', false)
            ->where('payment_status', 'paid')
            ->sum('amount')
            - (float) DailyRidePayment::whereDate('created_at', Carbon::today())
                ->where('is_refund', true)
                ->sum('amount');

        if ($todayRevenue <= 0) {
            $todayRevenue = (float) $todayTrips->sum('revenue_amount');
        }

        return [
            'today_total_trips' => $todayTrips->count(),
            'upcoming_trips' => $upcomingTripsCount,
            'booked_seats' => (int) $todayTrips->sum('booked_seats_count'),
            'available_seats' => (int) $todayTrips->sum('available_seats_count'),
            'today_revenue' => round(max(0, $todayRevenue), 2),
        ];
    }

    // =========================================================================
    // 1. ROUTE MANAGEMENT
    // =========================================================================

    public function routesList(Request $request)
    {
        $this->authorizeAbility('daily_rides');

        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');

        $routes = DailyRideRoute::with(['stops', 'reverseRoute'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('route_code', 'like', "%{$search}%")
                        ->orWhere('route_name', 'like', "%{$search}%")
                        ->orWhere('from_location', 'like', "%{$search}%")
                        ->orWhere('to_location', 'like', "%{$search}%");
                });
            })
            ->when($status !== '', fn($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->get();

        return response()->json(['success' => true, 'routes' => $routes]);
    }

    public function routeStore(Request $request)
    {
        $this->authorizeAbility('daily_rides_manage_routes');

        $data = $request->validate([
            'route_name' => 'required|string|max:150',
            'from_location' => 'required|string|max:150',
            'from_lat' => 'nullable|numeric|between:-90,90',
            'from_lng' => 'nullable|numeric|between:-180,180',
            'to_location' => 'required|string|max:150',
            'to_lat' => 'nullable|numeric|between:-90,90',
            'to_lng' => 'nullable|numeric|between:-180,180',
            'distance_km' => 'required|numeric|min:0',
            'estimated_duration_minutes' => 'required|integer|min:5|max:1440',
            'default_fare' => 'required|numeric|min:0',
            'status' => 'nullable|in:active,inactive',
            'stops' => 'nullable|array',
            'stops.*.stop_name' => 'required_with:stops|string|max:150',
            'stops.*.stop_sequence' => 'nullable|integer|min:1',
            'stops.*.pickup_allowed' => 'nullable|boolean',
            'stops.*.drop_allowed' => 'nullable|boolean',
            'stops.*.arrival_offset_minutes' => 'nullable|integer|min:0',
            'stops.*.landmark' => 'nullable|string|max:255',
            'stops.*.lat' => 'nullable|numeric|between:-90,90',
            'stops.*.lng' => 'nullable|numeric|between:-180,180',
        ]);

        $route = DB::transaction(function () use ($data) {
            $route = DailyRideRoute::create([
                'route_code' => DailyRideRoute::generateRouteCode(),
                'route_name' => $data['route_name'],
                'from_location' => $data['from_location'],
                'from_lat' => $data['from_lat'] ?? null,
                'from_lng' => $data['from_lng'] ?? null,
                'to_location' => $data['to_location'],
                'to_lat' => $data['to_lat'] ?? null,
                'to_lng' => $data['to_lng'] ?? null,
                'distance_km' => $data['distance_km'],
                'estimated_duration_minutes' => $data['estimated_duration_minutes'],
                'default_fare' => $data['default_fare'],
                'status' => $data['status'] ?? 'active',
            ]);

            $this->syncRouteStops($route, $data['stops'] ?? []);

            DailyRideAuditLog::record('route', $route->id, 'route_created', "Created route {$route->route_code}: {$route->route_name}.");

            return $route->load('stops');
        });

        return response()->json([
            'success' => true,
            'message' => 'Route created successfully.',
            'route' => $route,
        ]);
    }

    public function routeUpdate(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_routes');
        $route = DailyRideRoute::findOrFail($id);

        $data = $request->validate([
            'route_name' => 'required|string|max:150',
            'from_location' => 'required|string|max:150',
            'from_lat' => 'nullable|numeric|between:-90,90',
            'from_lng' => 'nullable|numeric|between:-180,180',
            'to_location' => 'required|string|max:150',
            'to_lat' => 'nullable|numeric|between:-90,90',
            'to_lng' => 'nullable|numeric|between:-180,180',
            'distance_km' => 'required|numeric|min:0',
            'estimated_duration_minutes' => 'required|integer|min:5|max:1440',
            'default_fare' => 'required|numeric|min:0',
            'status' => 'nullable|in:active,inactive',
            'stops' => 'nullable|array',
            'stops.*.stop_name' => 'required_with:stops|string|max:150',
            'stops.*.stop_sequence' => 'nullable|integer|min:1',
            'stops.*.pickup_allowed' => 'nullable|boolean',
            'stops.*.drop_allowed' => 'nullable|boolean',
            'stops.*.arrival_offset_minutes' => 'nullable|integer|min:0',
            'stops.*.landmark' => 'nullable|string|max:255',
            'stops.*.lat' => 'nullable|numeric|between:-90,90',
            'stops.*.lng' => 'nullable|numeric|between:-180,180',
        ]);

        DB::transaction(function () use ($route, $data) {
            $route->update([
                'route_name' => $data['route_name'],
                'from_location' => $data['from_location'],
                'from_lat' => $data['from_lat'] ?? null,
                'from_lng' => $data['from_lng'] ?? null,
                'to_location' => $data['to_location'],
                'to_lat' => $data['to_lat'] ?? null,
                'to_lng' => $data['to_lng'] ?? null,
                'distance_km' => $data['distance_km'],
                'estimated_duration_minutes' => $data['estimated_duration_minutes'],
                'default_fare' => $data['default_fare'],
                'status' => $data['status'] ?? $route->status,
            ]);

            $this->syncRouteStops($route, $data['stops'] ?? []);
            DailyRideAuditLog::record('route', $route->id, 'route_updated', "Updated route {$route->route_code}.");
        });

        return response()->json([
            'success' => true,
            'message' => 'Route updated successfully.',
            'route' => $route->fresh('stops'),
        ]);
    }

    public function routeToggleStatus(int $id)
    {
        $this->authorizeAbility('daily_rides_manage_routes');
        $route = DailyRideRoute::findOrFail($id);
        $route->update(['status' => $route->status === 'active' ? 'inactive' : 'active']);

        return response()->json([
            'success' => true,
            'message' => "Route {$route->route_code} marked as {$route->status}.",
            'status' => $route->status,
        ]);
    }

    public function routeCreateReverse(int $id)
    {
        $this->authorizeAbility('daily_rides_manage_routes');
        $source = DailyRideRoute::with('stops')->findOrFail($id);

        if ($source->reverse_route_id && $source->reverseRoute) {
            return response()->json([
                'success' => true,
                'message' => "Reverse route {$source->reverseRoute->route_code} already exists.",
                'route' => $source->reverseRoute->load('stops'),
            ]);
        }

        $reverse = DB::transaction(function () use ($source) {
            $reverse = DailyRideRoute::create([
                'route_code' => DailyRideRoute::generateRouteCode(),
                'route_name' => "{$source->to_location} → {$source->from_location}",
                'from_location' => $source->to_location,
                'from_lat' => $source->to_lat,
                'from_lng' => $source->to_lng,
                'to_location' => $source->from_location,
                'to_lat' => $source->from_lat,
                'to_lng' => $source->from_lng,
                'distance_km' => $source->distance_km,
                'estimated_duration_minutes' => $source->estimated_duration_minutes,
                'default_fare' => $source->default_fare,
                'reverse_route_id' => $source->id,
                'status' => $source->status,
            ]);

            $source->update(['reverse_route_id' => $reverse->id]);

            $totalDuration = (int) $source->estimated_duration_minutes;
            $reversedStops = $source->stops->sortByDesc('stop_sequence')->values();
            foreach ($reversedStops as $idx => $s) {
                DailyRideRouteStop::create([
                    'route_id' => $reverse->id,
                    'stop_name' => $s->stop_name,
                    'stop_sequence' => $idx + 1,
                    'pickup_allowed' => $s->drop_allowed,
                    'drop_allowed' => $s->pickup_allowed,
                    'arrival_offset_minutes' => max(0, $totalDuration - (int) $s->arrival_offset_minutes),
                    'landmark' => $s->landmark,
                    'lat' => $s->lat,
                    'lng' => $s->lng,
                ]);
            }

            DailyRideAuditLog::record('route', $reverse->id, 'reverse_route_created', "Created reverse route {$reverse->route_code} from {$source->route_code}.");

            return $reverse->load('stops');
        });

        return response()->json([
            'success' => true,
            'message' => "Reverse route {$reverse->route_code} created successfully.",
            'route' => $reverse,
        ]);
    }

    private function syncRouteStops(DailyRideRoute $route, array $stops): void
    {
        $route->stops()->delete();
        foreach (array_values($stops) as $idx => $s) {
            if (empty(trim((string) ($s['stop_name'] ?? '')))) {
                continue;
            }
            DailyRideRouteStop::create([
                'route_id' => $route->id,
                'stop_name' => trim($s['stop_name']),
                'stop_sequence' => (int) ($s['stop_sequence'] ?? ($idx + 1)),
                'pickup_allowed' => (bool) ($s['pickup_allowed'] ?? true),
                'drop_allowed' => (bool) ($s['drop_allowed'] ?? true),
                'arrival_offset_minutes' => (int) ($s['arrival_offset_minutes'] ?? 0),
                'landmark' => $s['landmark'] ?? null,
                'lat' => $s['lat'] ?? null,
                'lng' => $s['lng'] ?? null,
            ]);
        }
    }

    // =========================================================================
    // 2. RECURRING SCHEDULE MANAGEMENT
    // =========================================================================

    public function schedulesList(Request $request)
    {
        $this->authorizeAbility('daily_rides');

        $routeId = $request->query('route_id');
        $status = $request->query('status');

        $schedules = DailyRideSchedule::with(['route.reverseRoute', 'car', 'physicalVehicle', 'driver', 'days', 'exceptions'])
            ->withCount('trips')
            ->when($routeId, fn($q) => $q->where('route_id', $routeId))
            ->when($status, fn($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->get();

        return response()->json(['success' => true, 'schedules' => $schedules]);
    }

    public function scheduleStore(Request $request)
    {
        $this->authorizeAbility('daily_rides_manage_schedules');

        $data = $request->validate([
            'schedule_name' => 'required|string|max:150',
            'route_id' => 'required|exists:daily_ride_routes,id',
            'car_id' => 'nullable|required_without:physical_vehicle_id|exists:car,id',
            'physical_vehicle_id' => 'nullable|required_without:vehicle_registration_number|exists:physical_vehicles,id',
            'vehicle_registration_number' => 'nullable|required_without:physical_vehicle_id|string|max:40',
            'driver_id' => 'nullable|exists:daily_ride_drivers,id',
            'driver_name' => 'nullable|string|max:120',
            'departure_time' => 'required|date_format:H:i',
            'arrival_time' => 'required|date_format:H:i',
            'passenger_capacity' => 'nullable|integer|min:1|max:80',
            'fare_per_seat' => 'required|numeric|min:0',
            'booking_cutoff_minutes' => 'nullable|integer|min:0|max:720',
            'frequency' => 'required|in:daily,weekly,one_time',
            'weekdays' => 'nullable|array',
            'weekdays.*' => 'integer|between:1,7',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date',
            'no_end_date' => 'nullable|boolean',
            'online_booking_enabled' => 'nullable|boolean',
            'status' => 'nullable|in:active,paused,inactive',
            'advance_window_days' => 'nullable|integer|min:1|max:90',
            'add_return_trip' => 'nullable|boolean',
            'return_route_id' => 'nullable|exists:daily_ride_routes,id',
            'return_departure_time' => 'nullable|required_if:add_return_trip,1|date_format:H:i',
            'return_arrival_time' => 'nullable|required_if:add_return_trip,1|date_format:H:i',
            'return_fare_per_seat' => 'nullable|numeric|min:0',
        ]);

        $driverId = $this->resolveDriverId($data);
        $vehicle = $this->resolvePhysicalVehicle($data, $driverId);
        $data['physical_vehicle_id'] = $vehicle->id;
        $data['car_id'] = $vehicle->car_id;
        $data['driver_id'] = $driverId ?? $vehicle->driver_id;
        $data['passenger_capacity'] = !empty($data['passenger_capacity'])
            ? (int) $data['passenger_capacity']
            : $vehicle->bookable_passenger_capacity;
        $data['no_end_date'] = $data['frequency'] === 'one_time' ? false : (bool) ($data['no_end_date'] ?? empty($data['end_date']));

        // Validate primary schedule conflicts
        $this->conflictService->validateSchedulePayload($data);

        // Validate return trip schedule payload before DB write if requested
        $returnData = null;
        if (!empty($data['add_return_trip'])) {
            $primaryRoute = DailyRideRoute::findOrFail($data['route_id']);
            $returnRouteId = $data['return_route_id'] ?? $primaryRoute->reverse_route_id;
            if (!$returnRouteId) {
                throw ValidationException::withMessages([
                    'return_route_id' => ['Please select a return route or create a reverse route first.'],
                ]);
            }
            $returnData = [
                'schedule_name' => $data['schedule_name'] . ' (Return)',
                'route_id' => $returnRouteId,
                'car_id' => $data['car_id'],
                'physical_vehicle_id' => $data['physical_vehicle_id'],
                'driver_id' => $data['driver_id'],
                'departure_time' => $data['return_departure_time'],
                'arrival_time' => $data['return_arrival_time'],
                'passenger_capacity' => $data['passenger_capacity'],
                'fare_per_seat' => $data['return_fare_per_seat'] ?? $data['fare_per_seat'],
                'booking_cutoff_minutes' => $data['booking_cutoff_minutes'] ?? 15,
                'frequency' => $data['frequency'],
                'weekdays' => $data['weekdays'] ?? [],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'no_end_date' => $data['no_end_date'],
                'online_booking_enabled' => $data['online_booking_enabled'] ?? true,
                'status' => $data['status'] ?? 'active',
                'advance_window_days' => $data['advance_window_days'] ?? config('daily_rides.advance_booking_window_days', 30),
            ];

            // Validate against primary new time window + turnaround buffer as well
            $turnaround = (int) config('daily_rides.default_turnaround_minutes', 15);
            $pDep = $this->timeToMin($data['departure_time']) - $turnaround;
            $pArr = $this->timeToMin($data['arrival_time']) + $turnaround;
            $rDep = $this->timeToMin($returnData['departure_time']);
            $rArr = $this->timeToMin($returnData['arrival_time']);
            if ($pDep < $rArr && $pArr > $rDep) {
                throw ValidationException::withMessages([
                    'return_departure_time' => ["Return trip time overlaps with onward trip (including {$turnaround} min turnaround buffer)."],
                ]);
            }
            $this->conflictService->validateSchedulePayload($returnData);
        }

        $created = DB::transaction(function () use ($data, $returnData) {
            $schedule = $this->persistSchedule($data);
            $genPrimary = $this->tripGenerationService->generateForSchedule($schedule);

            $returnSchedule = null;
            $genReturn = ['created' => 0, 'skipped' => 0];
            if ($returnData) {
                $returnData['parent_schedule_id'] = $schedule->id;
                $returnSchedule = $this->persistSchedule($returnData);
                $genReturn = $this->tripGenerationService->generateForSchedule($returnSchedule);
            }

            return [
                'schedule' => $schedule->load(['route', 'physicalVehicle', 'driver', 'days']),
                'return_schedule' => $returnSchedule?->load(['route', 'physicalVehicle', 'driver', 'days']),
                'trips_created' => $genPrimary['created'] + $genReturn['created'],
            ];
        });

        return response()->json([
            'success' => true,
            'message' => "Schedule created successfully. Generated {$created['trips_created']} upcoming trip(s).",
            'data' => $created,
        ]);
    }

    public function scheduleUpdate(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_schedules');
        $schedule = DailyRideSchedule::findOrFail($id);

        $data = $request->validate([
            'schedule_name' => 'required|string|max:150',
            'route_id' => 'required|exists:daily_ride_routes,id',
            'car_id' => 'nullable|required_without:physical_vehicle_id|exists:car,id',
            'physical_vehicle_id' => 'nullable|required_without:vehicle_registration_number|exists:physical_vehicles,id',
            'vehicle_registration_number' => 'nullable|required_without:physical_vehicle_id|string|max:40',
            'driver_id' => 'nullable|exists:daily_ride_drivers,id',
            'driver_name' => 'nullable|string|max:120',
            'departure_time' => 'required|date_format:H:i',
            'arrival_time' => 'required|date_format:H:i',
            'passenger_capacity' => 'nullable|integer|min:1|max:80',
            'fare_per_seat' => 'required|numeric|min:0',
            'booking_cutoff_minutes' => 'nullable|integer|min:0|max:720',
            'frequency' => 'required|in:daily,weekly,one_time',
            'weekdays' => 'nullable|array',
            'weekdays.*' => 'integer|between:1,7',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date',
            'no_end_date' => 'nullable|boolean',
            'online_booking_enabled' => 'nullable|boolean',
            'status' => 'nullable|in:active,paused,inactive',
            'advance_window_days' => 'nullable|integer|min:1|max:90',
            'apply_scope' => 'nullable|in:future_trips,schedule_only',
        ]);

        $driverId = $this->resolveDriverId($data);
        $vehicle = $this->resolvePhysicalVehicle($data, $driverId);
        $data['physical_vehicle_id'] = $vehicle->id;
        $data['car_id'] = $vehicle->car_id;
        $data['driver_id'] = $driverId ?? $vehicle->driver_id;
        $data['passenger_capacity'] = !empty($data['passenger_capacity'])
            ? (int) $data['passenger_capacity']
            : $vehicle->bookable_passenger_capacity;
        $data['no_end_date'] = $data['frequency'] === 'one_time' ? false : (bool) ($data['no_end_date'] ?? empty($data['end_date']));

        $this->conflictService->validateSchedulePayload($data, $schedule->id);

        $updatedCount = DB::transaction(function () use ($schedule, $data) {
            $schedule->update([
                'schedule_name' => $data['schedule_name'],
                'route_id' => $data['route_id'],
                'car_id' => $data['car_id'],
                'physical_vehicle_id' => $data['physical_vehicle_id'],
                'driver_id' => $data['driver_id'] ?? null,
                'departure_time' => $data['departure_time'] . ':00',
                'arrival_time' => $data['arrival_time'] . ':00',
                'passenger_capacity' => $data['passenger_capacity'],
                'fare_per_seat' => $data['fare_per_seat'],
                'booking_cutoff_minutes' => $data['booking_cutoff_minutes'] ?? 15,
                'frequency' => $data['frequency'],
                'start_date' => $data['start_date'],
                'end_date' => $data['no_end_date'] ? null : ($data['end_date'] ?? null),
                'no_end_date' => $data['no_end_date'],
                'online_booking_enabled' => (bool) ($data['online_booking_enabled'] ?? true),
                'status' => $data['status'] ?? $schedule->status,
                'advance_window_days' => $data['advance_window_days'] ?? $schedule->advance_window_days,
            ]);

            $schedule->days()->delete();
            if ($data['frequency'] === 'weekly') {
                foreach (array_unique($data['weekdays'] ?? []) as $day) {
                    $schedule->days()->create(['weekday' => (int) $day]);
                }
            }

            DailyRideAuditLog::record('schedule', $schedule->id, 'schedule_updated', "Updated schedule {$schedule->schedule_code}.");

            if (($data['apply_scope'] ?? 'future_trips') === 'future_trips') {
                return $this->exceptionService->propagateScheduleUpdateToFutureTrips($schedule->fresh());
            }

            return 0;
        });

        return response()->json([
            'success' => true,
            'message' => "Schedule updated successfully. {$updatedCount} future trip(s) synced.",
            'schedule' => $schedule->fresh(['route', 'physicalVehicle', 'driver', 'days']),
        ]);
    }

    public function scheduleToggleStatus(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_schedules');
        $schedule = DailyRideSchedule::findOrFail($id);

        $request->validate(['status' => 'required|in:active,paused,inactive']);
        $schedule->update(['status' => $request->status]);

        $generated = 0;
        if ($request->status === 'active') {
            $res = $this->tripGenerationService->generateForSchedule($schedule);
            $generated = $res['created'];
        }

        DailyRideAuditLog::record('schedule', $schedule->id, 'schedule_status_changed', "Schedule {$schedule->schedule_code} set to {$request->status}.");

        return response()->json([
            'success' => true,
            'message' => "Schedule set to {$request->status}." . ($generated > 0 ? " Generated {$generated} trip(s)." : ''),
            'status' => $schedule->status,
        ]);
    }

    public function scheduleSkipDate(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_schedules');
        $schedule = DailyRideSchedule::findOrFail($id);
        $data = $request->validate([
            'exception_date' => 'required|date',
            'reason' => 'nullable|string|max:255',
        ]);

        $res = $this->exceptionService->skipScheduleDate($schedule, $data['exception_date'], $data['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => "Date {$data['exception_date']} skipped on {$schedule->schedule_code}. Affected bookings: {$res['affected_bookings']}.",
            'data' => $res,
        ]);
    }

    private function resolveDriverId(array $data): ?int
    {
        if (!empty($data['driver_id'])) {
            return (int) $data['driver_id'];
        }
        $name = trim((string) ($data['driver_name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $driver = DailyRideDriver::whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
        if (!$driver) {
            $driver = DailyRideDriver::create([
                'name' => $name,
                'mobile' => 'N/A',
                'status' => 'active',
            ]);
        }
        return $driver->id;
    }

    private function resolvePhysicalVehicle(array $data, ?int $driverId = null): PhysicalVehicle
    {
        if (!empty($data['physical_vehicle_id'])) {
            return PhysicalVehicle::findOrFail($data['physical_vehicle_id']);
        }
        $reg = strtoupper(trim((string) $data['vehicle_registration_number']));
        $vehicle = PhysicalVehicle::whereRaw('UPPER(registration_number) = ?', [$reg])->first();
        if ($vehicle) {
            if ($driverId && !$vehicle->driver_id) {
                $vehicle->update(['driver_id' => $driverId]);
            }
            return $vehicle;
        }
        $car = Car::findOrFail($data['car_id']);
        $layout = $this->seatLayoutService->getOrCreateDefaultForCar($car);
        $paxCap = !empty($data['passenger_capacity'])
            ? (int) $data['passenger_capacity']
            : (int) $layout->passenger_capacity;

        return PhysicalVehicle::create([
            'car_id' => $car->id,
            'registration_number' => $reg,
            'driver_id' => $driverId,
            'seat_layout_id' => $layout->id,
            'registered_seating_capacity' => max((int) $layout->registered_capacity, $paxCap + 1),
            'bookable_passenger_capacity' => $paxCap,
            'driver_seat_count' => (int) $layout->driver_seats ?: 1,
            'daily_rides_enabled' => true,
            'status' => 'active',
        ]);
    }

    private function persistSchedule(array $data): DailyRideSchedule
    {
        $schedule = DailyRideSchedule::create([
            'schedule_code' => DailyRideSchedule::generateScheduleCode(),
            'schedule_name' => $data['schedule_name'],
            'route_id' => $data['route_id'],
            'car_id' => $data['car_id'],
            'physical_vehicle_id' => $data['physical_vehicle_id'],
            'driver_id' => $data['driver_id'] ?? null,
            'departure_time' => $data['departure_time'] . ':00',
            'arrival_time' => $data['arrival_time'] . ':00',
            'passenger_capacity' => $data['passenger_capacity'],
            'fare_per_seat' => $data['fare_per_seat'],
            'booking_cutoff_minutes' => $data['booking_cutoff_minutes'] ?? 15,
            'frequency' => $data['frequency'],
            'start_date' => $data['start_date'],
            'end_date' => $data['no_end_date'] ? null : ($data['end_date'] ?? null),
            'no_end_date' => (bool) $data['no_end_date'],
            'online_booking_enabled' => (bool) ($data['online_booking_enabled'] ?? true),
            'status' => $data['status'] ?? 'active',
            'advance_window_days' => $data['advance_window_days'] ?? config('daily_rides.advance_booking_window_days', 30),
            'parent_schedule_id' => $data['parent_schedule_id'] ?? null,
        ]);

        if ($data['frequency'] === 'weekly') {
            foreach (array_unique($data['weekdays'] ?? []) as $day) {
                $schedule->days()->create(['weekday' => (int) $day]);
            }
        }

        DailyRideAuditLog::record('schedule', $schedule->id, 'schedule_created', "Created schedule {$schedule->schedule_code}: {$schedule->schedule_name}.");

        return $schedule;
    }

    private function timeToMin(string $time): int
    {
        [$h, $m] = explode(':', $time);
        return ((int) $h * 60) + (int) $m;
    }

    // =========================================================================
    // 3. DAILY TRIPS MANAGEMENT & TRIP DETAILS
    // =========================================================================

    public function tripsList(Request $request)
    {
        $this->authorizeAbility('daily_rides');
        $this->tripGenerationService->releaseExpiredHolds();

        $date = $request->query('journey_date');
        $routeId = $request->query('route_id');
        $vehicleId = $request->query('physical_vehicle_id');
        $driverId = $request->query('driver_id');
        $status = $request->query('trip_status');

        $trips = DailyRideTrip::with(['route', 'car', 'physicalVehicle', 'driver', 'schedule'])
            ->when($date, fn($q) => $q->whereDate('journey_date', $date))
            ->when($routeId, fn($q) => $q->where('route_id', $routeId))
            ->when($vehicleId, fn($q) => $q->where('physical_vehicle_id', $vehicleId))
            ->when($driverId, fn($q) => $q->where('driver_id', $driverId))
            ->when($status, fn($q) => $q->where('trip_status', $status))
            ->orderBy('journey_date')
            ->orderBy('departure_time')
            ->limit(250)
            ->get();

        return response()->json(['success' => true, 'trips' => $trips]);
    }

    public function tripGenerateNow()
    {
        $this->authorizeAbility('daily_rides_manage_schedules');
        $res = $this->tripGenerationService->generateAllActiveSchedules();

        return response()->json([
            'success' => true,
            'message' => "Trip generation completed. Created: {$res['created']}, Skipped (existing): {$res['skipped']}.",
            'result' => $res,
        ]);
    }

    public function tripShow(int $id)
    {
        $this->authorizeAbility('daily_rides');
        $this->tripGenerationService->releaseExpiredHolds($id);

        $trip = DailyRideTrip::with([
            'route.stops',
            'car',
            'physicalVehicle.seatLayout',
            'driver',
            'seatLayout',
            'seats' => fn($q) => $q->with('booking:id,booking_number,customer_name,customer_mobile,payment_status,booking_status')->orderBy('row_index')->orderBy('col_index'),
            'bookings' => fn($q) => $q->with(['passengers', 'payments'])->orderByDesc('created_at'),
            'passengers' => fn($q) => $q->with('booking:id,booking_number,payment_status,booking_status')->orderBy('seat_number'),
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'trip' => $trip,
        ]);
    }

    public function tripUpdateStatus(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_trips');
        $request->validate([
            'trip_status' => 'required|in:scheduled,ready_for_departure,in_transit,completed,cancelled',
            'reason' => 'nullable|string|max:255',
        ]);

        $trip = DailyRideTrip::findOrFail($id);
        $updated = $this->exceptionService->modifySingleTrip($trip, [
            'trip_status' => $request->trip_status,
            'reason' => $request->reason ?: "Trip status updated to {$request->trip_status}",
        ]);

        if ($request->trip_status === 'completed') {
            DailyRideBooking::where('trip_id', $trip->id)
                ->where('booking_status', 'confirmed')
                ->update(['booking_status' => 'completed']);
        }

        return response()->json([
            'success' => true,
            'message' => "Trip {$trip->trip_code} status changed to " . str_replace('_', ' ', $request->trip_status) . '.',
            'trip' => $updated,
        ]);
    }

    public function tripPreviewAffected(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_trips');
        $trip = DailyRideTrip::findOrFail($id);
        $vehicleId = $request->query('replacement_vehicle_id') ? (int) $request->query('replacement_vehicle_id') : null;

        return response()->json([
            'success' => true,
            'preview' => $this->exceptionService->previewAffectedPassengers($trip, $vehicleId),
        ]);
    }

    public function tripModify(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_trips');
        $trip = DailyRideTrip::findOrFail($id);

        $data = $request->validate([
            'physical_vehicle_id' => 'required|exists:physical_vehicles,id',
            'driver_id' => 'nullable|exists:daily_ride_drivers,id',
            'departure_time' => 'required|string',
            'arrival_time' => 'required|string',
            'fare_per_seat' => 'required|numeric|min:0',
            'trip_status' => 'required|in:scheduled,ready_for_departure,in_transit,completed,cancelled',
            'online_booking_enabled' => 'nullable|boolean',
            'reason' => 'nullable|string|max:255',
        ]);

        try {
            $updated = $this->exceptionService->modifySingleTrip($trip, $data);
            return response()->json([
                'success' => true,
                'message' => "Trip {$trip->trip_code} updated successfully.",
                'trip' => $updated,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    // =========================================================================
    // 4. WEEKLY CALENDAR
    // =========================================================================

    public function calendarData(Request $request)
    {
        $this->authorizeAbility('daily_rides');
        $tz = $this->tz();
        $refDate = $request->query('date') ? Carbon::parse($request->query('date'), $tz) : Carbon::now($tz);
        $weekStart = $refDate->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        $trips = DailyRideTrip::with(['route', 'physicalVehicle', 'driver'])
            ->whereBetween('journey_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->when($request->query('route_id'), fn($q, $v) => $q->where('route_id', $v))
            ->when($request->query('physical_vehicle_id'), fn($q, $v) => $q->where('physical_vehicle_id', $v))
            ->orderBy('departure_time')
            ->get();

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $weekStart->copy()->addDays($i);
            $days[] = [
                'date' => $d->toDateString(),
                'label' => $d->format('D'),
                'display' => $d->format('d M'),
                'is_today' => $d->isSameDay(Carbon::now($tz)),
            ];
        }

        $timeSlots = $trips->pluck('departure_time')
            ->map(fn($t) => substr($t, 0, 5))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekEnd->toDateString(),
            'days' => $days,
            'time_slots' => $timeSlots,
            'trips' => $trips,
        ]);
    }

    // =========================================================================
    // 5. ADMIN SEAT BOOKING & BOOKINGS TAB
    // =========================================================================

    public function searchCustomers(Request $request)
    {
        $this->authorizeAbility('daily_rides_book_seats');
        $q = trim((string) $request->query('q', ''));
        $customers = Customer::where('status', 1)
            ->when($q !== '', function ($query) use ($q) {
                $query->where('mobile', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%");
            })
            ->orderBy('name')
            ->limit(12)
            ->get(['id', 'name', 'mobile', 'email']);

        return response()->json(['success' => true, 'customers' => $customers]);
    }

    public function bookingAvailableTrips(Request $request)
    {
        $this->authorizeAbility('daily_rides_book_seats');
        $this->tripGenerationService->releaseExpiredHolds();

        $request->validate([
            'route_id' => 'required|exists:daily_ride_routes,id',
            'journey_date' => 'required|date',
        ]);

        $trips = DailyRideTrip::with(['route.stops', 'physicalVehicle.car', 'physicalVehicle.seatLayout', 'driver'])
            ->where('route_id', $request->route_id)
            ->whereDate('journey_date', $request->journey_date)
            ->whereIn('trip_status', ['scheduled', 'ready_for_departure'])
            ->orderBy('departure_time')
            ->get();

        return response()->json(['success' => true, 'trips' => $trips]);
    }

    public function holdSeats(Request $request)
    {
        $this->authorizeAbility('daily_rides_book_seats');
        $data = $request->validate([
            'trip_id' => 'required|exists:daily_ride_trips,id',
            'seat_numbers' => 'required|array|min:1',
            'seat_numbers.*' => 'required|string',
        ]);

        try {
            $hold = $this->seatBookingService->holdSeats((int) $data['trip_id'], $data['seat_numbers'], null, false);
            return response()->json(['success' => true, 'hold' => $hold]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }
    }

    public function releaseSeats(Request $request)
    {
        $this->authorizeAbility('daily_rides_book_seats');
        $data = $request->validate([
            'trip_id' => 'required|exists:daily_ride_trips,id',
            'hold_token' => 'nullable|string',
            'seat_numbers' => 'nullable|array',
        ]);

        $count = $this->seatBookingService->releaseSeats(
            (int) $data['trip_id'],
            $data['hold_token'] ?? null,
            $data['seat_numbers'] ?? null
        );

        return response()->json(['success' => true, 'released' => $count]);
    }

    public function storeBooking(Request $request)
    {
        $this->authorizeAbility('daily_rides_book_seats');

        $data = $request->validate([
            'trip_id' => 'required|exists:daily_ride_trips,id',
            'hold_token' => 'nullable|string',
            'customer_id' => 'nullable|exists:customers,id',
            'customer_name' => 'required|string|max:150',
            'customer_mobile' => 'required|string|max:20',
            'customer_email' => 'nullable|email|max:150',
            'pickup_stop_id' => 'nullable|exists:daily_ride_route_stops,id',
            'drop_stop_id' => 'nullable|exists:daily_ride_route_stops,id',
            'pickup_point' => 'nullable|string|max:200',
            'drop_point' => 'nullable|string|max:200',
            'seat_numbers' => 'required|array|min:1',
            'seat_numbers.*' => 'required|string',
            'passengers' => 'required|array|min:1',
            'passengers.*.seat_number' => 'required|string',
            'passengers.*.passenger_name' => 'required|string|max:150',
            'passengers.*.mobile' => 'required|string|max:20',
            'passengers.*.age' => 'nullable|integer|min:1|max:120',
            'passengers.*.gender' => 'nullable|in:male,female,other',
            'passengers.*.pickup_point' => 'nullable|string|max:200',
            'passengers.*.drop_point' => 'nullable|string|max:200',
            'booking_source' => 'required|in:admin,website,phone,counter',
            'payment_method' => 'required|in:cash,upi,online,pay_at_boarding',
            'payment_status' => 'nullable|in:pending,paid',
            'transaction_id' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $booking = $this->seatBookingService->createBooking($data);
            return response()->json([
                'success' => true,
                'message' => "Booking {$booking->booking_number} confirmed for " . implode(', ', $booking->seat_numbers_json ?? []),
                'booking' => $booking,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }
    }

    public function bookingsList(Request $request)
    {
        $this->authorizeAbility('daily_rides');
        $this->tripGenerationService->releaseExpiredHolds();

        $date = $request->query('journey_date');
        $routeId = $request->query('route_id');
        $bookingStatus = $request->query('booking_status');
        $paymentStatus = $request->query('payment_status');
        $search = trim((string) $request->query('search', ''));

        $bookings = DailyRideBooking::with(['trip.route', 'trip.physicalVehicle', 'passengers'])
            ->when($date, fn($q) => $q->whereHas('trip', fn($t) => $t->whereDate('journey_date', $date)))
            ->when($routeId, fn($q) => $q->whereHas('trip', fn($t) => $t->where('route_id', $routeId)))
            ->when($bookingStatus, fn($q) => $q->where('booking_status', $bookingStatus))
            ->when($paymentStatus, fn($q) => $q->where('payment_status', $paymentStatus))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('booking_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_mobile', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id')
            ->limit(250)
            ->get();

        return response()->json(['success' => true, 'bookings' => $bookings]);
    }

    public function bookingShow(int $id)
    {
        $this->authorizeAbility('daily_rides');
        $booking = DailyRideBooking::with([
            'trip.route.stops',
            'trip.physicalVehicle.car',
            'trip.driver',
            'trip.seats',
            'customer',
            'passengers',
            'payments',
        ])->findOrFail($id);

        return response()->json(['success' => true, 'booking' => $booking]);
    }

    public function bookingTicketPdf(int $id)
    {
        $this->authorizeAbility('daily_rides');
        $booking = DailyRideBooking::with([
            'trip.route',
            'trip.physicalVehicle.car',
            'trip.driver',
            'passengers',
            'payments',
        ])->findOrFail($id);

        $pdf = Pdf::loadView('dailyRides.pdf.ticket', compact('booking'));
        if (request()->boolean('stream') || request()->boolean('print')) {
            return $pdf->stream("Ticket-{$booking->booking_number}.pdf");
        }
        return $pdf->download("Ticket-{$booking->booking_number}.pdf");
    }

    public function bookingChangeSeats(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_book_seats');
        $data = $request->validate([
            'seat_numbers' => 'required|array|min:1',
            'seat_numbers.*' => 'required|string',
        ]);

        try {
            $booking = $this->seatBookingService->changeSeats($id, $data['seat_numbers']);
            return response()->json([
                'success' => true,
                'message' => 'Seats updated successfully.',
                'booking' => $booking,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }
    }

    public function bookingCancel(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_cancel_bookings');
        $data = $request->validate([
            'reason' => 'nullable|string|max:255',
            'refund_amount' => 'nullable|numeric|min:0',
            'refund_method' => 'nullable|string|max:50',
        ]);

        $booking = $this->seatBookingService->cancelBooking(
            $id,
            $data['reason'] ?? null,
            isset($data['refund_amount']) ? (float) $data['refund_amount'] : null,
            $data['refund_method'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => "Booking {$booking->booking_number} cancelled.",
            'booking' => $booking,
        ]);
    }

    public function bookingRecordPayment(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_manage_payments');
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,upi,online,pay_at_boarding',
            'transaction_id' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:300',
        ]);

        try {
            $booking = $this->seatBookingService->recordPayment($id, $data);
            return response()->json([
                'success' => true,
                'message' => 'Payment recorded successfully.',
                'booking' => $booking,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function bookingProcessRefund(Request $request, int $id)
    {
        $this->authorizeAbility('daily_rides_process_refunds');
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'nullable|string|max:50',
            'transaction_id' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:300',
        ]);

        try {
            $booking = $this->seatBookingService->processRefund($id, $data);
            return response()->json([
                'success' => true,
                'message' => 'Refund processed successfully.',
                'booking' => $booking,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function bookingResendConfirmation(int $id)
    {
        $this->authorizeAbility('daily_rides');
        $booking = DailyRideBooking::with('trip.route')->findOrFail($id);
        Log::info("DailyRide ticket confirmation resent for {$booking->booking_number} to {$booking->customer_mobile}");
        DailyRideAuditLog::record('booking', $booking->id, 'confirmation_resent', "Confirmation resent to {$booking->customer_mobile}.");

        return response()->json([
            'success' => true,
            'message' => "Confirmation queued for {$booking->customer_name} ({$booking->customer_mobile}).",
        ]);
    }

    // =========================================================================
    // 6. PASSENGER MANAGEMENT & EXPORTS
    // =========================================================================

    public function updateBoardingStatus(Request $request, int $passengerId)
    {
        $this->authorizeAbility('daily_rides_manage_trips');
        $data = $request->validate([
            'boarding_status' => 'required|in:pending,boarded,dropped,no_show',
        ]);

        $passenger = DailyRideBookingPassenger::with('booking')->findOrFail($passengerId);
        $passenger->update([
            'boarding_status' => $data['boarding_status'],
            'boarded_at' => $data['boarding_status'] === 'boarded' ? now() : $passenger->boarded_at,
        ]);

        if ($data['boarding_status'] === 'no_show' && $passenger->booking) {
            $allNoShow = $passenger->booking->passengers()->where('boarding_status', '!=', 'no_show')->count() === 0;
            if ($allNoShow) {
                $passenger->booking->update(['booking_status' => 'no_show']);
            }
        }

        DailyRideAuditLog::record('passenger', $passenger->id, 'boarding_updated', "Passenger {$passenger->passenger_name} (Seat {$passenger->seat_number}) marked {$data['boarding_status']}.");

        return response()->json([
            'success' => true,
            'message' => 'Boarding status updated.',
            'passenger' => $passenger->fresh(),
        ]);
    }

    public function exportPassengersPdf(int $tripId)
    {
        $this->authorizeAbility('daily_rides');
        $trip = DailyRideTrip::with([
            'route',
            'physicalVehicle.car',
            'driver',
            'passengers' => fn($q) => $q->with('booking')->orderBy('seat_number'),
        ])->findOrFail($tripId);

        $pdf = Pdf::loadView('dailyRides.pdf.passengers', compact('trip'));
        if (request()->boolean('print') || request()->boolean('stream')) {
            return $pdf->stream("Passengers-{$trip->trip_code}.pdf");
        }
        return $pdf->download("Passengers-{$trip->trip_code}.pdf");
    }

    public function exportPassengersExcel(int $tripId)
    {
        $this->authorizeAbility('daily_rides');
        $trip = DailyRideTrip::with(['route', 'physicalVehicle', 'passengers.booking'])->findOrFail($tripId);

        $filename = "Passengers-{$trip->trip_code}.csv";
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($trip) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['Trip Code', 'Route', 'Journey Date', 'Vehicle', 'Seat No', 'Booking No', 'Passenger Name', 'Mobile', 'Pickup Point', 'Drop Point', 'Payment Status', 'Boarding Status']);
            foreach ($trip->passengers as $p) {
                fputcsv($out, [
                    $trip->trip_code,
                    $trip->route?->route_name,
                    $trip->journey_date?->format('Y-m-d'),
                    $trip->physicalVehicle?->registration_number,
                    $p->seat_number,
                    $p->booking?->booking_number,
                    $p->passenger_name,
                    $p->mobile,
                    $p->pickup_point,
                    $p->drop_point,
                    $p->booking?->payment_status,
                    $p->boarding_status,
                ]);
            }
            fclose($out);
        }, 200, $headers);
    }

    // =========================================================================
    // 7. REPORTS & EXPORTS
    // =========================================================================

    public function reportsData(Request $request)
    {
        $this->authorizeAbility('daily_rides_view_reports');
        return response()->json([
            'success' => true,
            'report' => $this->buildReportPayload($request),
        ]);
    }

    public function exportReportsExcel(Request $request)
    {
        $this->authorizeAbility('daily_rides_view_reports');
        $report = $this->buildReportPayload($request);

        $filename = "DailyRides-Report-{$report['start_date']}-to-{$report['end_date']}.csv";
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($report) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['SBD Daily Rides Report', $report['start_date'] . ' to ' . $report['end_date']]);
            fputcsv($out, []);
            fputcsv($out, ['Metric', 'Value']);
            foreach ($report['summary'] as $k => $v) {
                fputcsv($out, [ucwords(str_replace('_', ' ', $k)), $v]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Route-wise Revenue', 'Trips', 'Booked Seats', 'Revenue (INR)']);
            foreach ($report['route_revenue'] as $r) {
                fputcsv($out, [$r['route_name'], $r['trips'], $r['seats'], $r['revenue']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Vehicle-wise Revenue', 'Model', 'Trips', 'Booked Seats', 'Revenue (INR)']);
            foreach ($report['vehicle_revenue'] as $v) {
                fputcsv($out, [$v['registration_number'], $v['car_name'], $v['trips'], $v['seats'], $v['revenue']]);
            }
            fclose($out);
        }, 200, $headers);
    }

    public function exportReportsPdf(Request $request)
    {
        $this->authorizeAbility('daily_rides_view_reports');
        $report = $this->buildReportPayload($request);
        $pdf = Pdf::loadView('dailyRides.pdf.report', compact('report'));
        return $pdf->download("DailyRides-Report-{$report['start_date']}-to-{$report['end_date']}.pdf");
    }

    private function buildReportPayload(Request $request): array
    {
        $tz = $this->tz();
        $startDate = $request->query('start_date') ?: Carbon::now($tz)->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: Carbon::now($tz)->endOfMonth()->toDateString();
        $routeId = $request->query('route_id');

        $trips = DailyRideTrip::with(['route', 'physicalVehicle.car'])
            ->whereBetween('journey_date', [$startDate, $endDate])
            ->when($routeId, fn($q) => $q->where('route_id', $routeId))
            ->get();

        $tripIds = $trips->pluck('id');
        $bookings = DailyRideBooking::whereIn('trip_id', $tripIds)->get();
        $bookingIds = $bookings->pluck('id');
        $payments = DailyRidePayment::whereIn('booking_id', $bookingIds)->get();

        $totalCapacity = (int) $trips->where('trip_status', '!=', 'cancelled')->sum('total_passenger_seats');
        $bookedSeats = (int) $trips->where('trip_status', '!=', 'cancelled')->sum('booked_seats_count');
        $occupancyPct = $totalCapacity > 0 ? round(($bookedSeats / $totalCapacity) * 100, 1) : 0;

        $cashCollection = (float) $payments->where('is_refund', false)->where('payment_status', 'paid')
            ->filter(fn($p) => strtoupper($p->payment_method) === 'CASH')->sum('amount');
        $onlineCollection = (float) $payments->where('is_refund', false)->where('payment_status', 'paid')
            ->filter(fn($p) => strtoupper($p->payment_method) !== 'CASH')->sum('amount');
        $refundAmount = (float) $payments->where('is_refund', true)->sum('amount');

        $pendingPayments = (float) $bookings->whereNotIn('booking_status', ['cancelled', 'expired'])
            ->sum(fn($b) => max(0, (float) $b->total_fare - (float) $b->paid_amount));

        $todayStr = Carbon::now($tz)->toDateString();
        $monthPrefix = Carbon::now($tz)->format('Y-m');

        $dailyBookings = DailyRideBooking::whereHas('trip', fn($t) => $t->whereDate('journey_date', $todayStr))
            ->whereNotIn('booking_status', ['cancelled', 'expired'])->count();
        $monthlyBookings = DailyRideBooking::whereHas('trip', fn($t) => $t->where('journey_date', 'like', "{$monthPrefix}%"))
            ->whereNotIn('booking_status', ['cancelled', 'expired'])->count();

        $routeRevenue = $trips->groupBy('route_id')->map(function ($group) {
            $first = $group->first();
            return [
                'route_id' => $first->route_id,
                'route_name' => $first->route?->route_name ?? 'Unknown',
                'trips' => $group->count(),
                'seats' => (int) $group->sum('booked_seats_count'),
                'revenue' => round((float) $group->sum('revenue_amount'), 2),
            ];
        })->values()->all();

        $vehicleRevenue = $trips->groupBy('physical_vehicle_id')->map(function ($group) {
            $first = $group->first();
            return [
                'physical_vehicle_id' => $first->physical_vehicle_id,
                'registration_number' => $first->physicalVehicle?->registration_number ?? 'N/A',
                'car_name' => $first->physicalVehicle?->car?->car_name ?? 'N/A',
                'trips' => $group->count(),
                'seats' => (int) $group->sum('booked_seats_count'),
                'revenue' => round((float) $group->sum('revenue_amount'), 2),
            ];
        })->values()->all();

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'summary' => [
                'daily_bookings' => $dailyBookings,
                'monthly_bookings' => $monthlyBookings,
                'total_trips' => $trips->count(),
                'completed_trips' => $trips->where('trip_status', 'completed')->count(),
                'cancelled_trips' => $trips->where('trip_status', 'cancelled')->count(),
                'passenger_count' => (int) $bookings->whereNotIn('booking_status', ['cancelled', 'expired'])->sum('passenger_count'),
                'seat_occupancy_percentage' => $occupancyPct,
                'cash_collection' => round($cashCollection, 2),
                'online_payments' => round($onlineCollection, 2),
                'pending_payments' => round($pendingPayments, 2),
                'refund_amounts' => round($refundAmount, 2),
            ],
            'route_revenue' => $routeRevenue,
            'vehicle_revenue' => $vehicleRevenue,
        ];
    }
}
