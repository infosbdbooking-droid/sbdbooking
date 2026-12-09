<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\DailyRideDriver;
use App\Models\PhysicalVehicle;
use App\Models\User;
use App\Models\VehicleSeatLayout;
use App\Services\DailyRides\SeatLayoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PhysicalVehicleController extends Controller
{
    public function __construct(protected SeatLayoutService $seatLayoutService)
    {
    }

    private function authorizeFleetOrDailyRides(): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(403, 'Unauthorized.');
        }
        if ($user->roles && strtolower($user->roles->title) === 'admin') {
            return;
        }
        if (!Gate::any(['car', 'daily_rides', 'daily_rides_manage_schedules'])) {
            abort(403, 'Insufficient permissions.');
        }
    }

    /**
     * List physical vehicles, layouts, and drivers for a car model (or all cars).
     */
    public function index(Request $request)
    {
        $this->authorizeFleetOrDailyRides();

        $carId = $request->query('car_id');
        $vehiclesQuery = PhysicalVehicle::with(['car', 'driver', 'seatLayout'])
            ->orderByDesc('id');

        if ($carId) {
            $vehiclesQuery->where('car_id', $carId);
        }

        // Sync any existing users with Driver role into daily_ride_drivers if not already linked
        $driverUsers = User::whereHas('roles', fn($q) => $q->where('title', 'LIKE', '%Driver%'))->get();
        foreach ($driverUsers as $du) {
            DailyRideDriver::firstOrCreate(
                ['user_id' => $du->id],
                [
                    'name' => $du->name,
                    'mobile' => $du->mobile ?? '',
                    'status' => $du->status ? 'active' : 'inactive',
                ]
            );
        }

        $car = $carId ? Car::find($carId) : null;
        if ($car) {
            $this->seatLayoutService->getOrCreateDefaultForCar($car);
        }

        $layouts = VehicleSeatLayout::when($carId, fn($q) => $q->where('car_id', $carId))
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $drivers = DailyRideDriver::where('status', 'active')->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'car' => $car,
            'vehicles' => $vehiclesQuery->get(),
            'layouts' => $layouts,
            'drivers' => $drivers,
        ]);
    }

    /**
     * Store a new physical vehicle against an existing Car model.
     */
    public function store(Request $request)
    {
        $this->authorizeFleetOrDailyRides();

        $data = $request->validate([
            'car_id' => 'required|exists:car,id',
            'registration_number' => 'required|string|max:40|unique:physical_vehicles,registration_number',
            'driver_id' => 'nullable|exists:daily_ride_drivers,id',
            'new_driver_name' => 'nullable|string|max:120',
            'new_driver_mobile' => 'nullable|string|max:20',
            'new_driver_license' => 'nullable|string|max:60',
            'seat_layout_id' => 'nullable|exists:vehicle_seat_layouts,id',
            'registered_seating_capacity' => 'required|integer|min:2|max:80',
            'bookable_passenger_capacity' => 'nullable|integer|min:1|max:79',
            'driver_seat_count' => 'nullable|integer|min:1|max:2',
            'daily_rides_enabled' => 'nullable|boolean',
            'status' => 'nullable|in:active,inactive',
            'notes' => 'nullable|string|max:500',
        ]);

        $car = Car::findOrFail($data['car_id']);

        $driverId = $data['driver_id'] ?? null;
        if (!$driverId && !empty($data['new_driver_name']) && !empty($data['new_driver_mobile'])) {
            $driver = DailyRideDriver::create([
                'name' => $data['new_driver_name'],
                'mobile' => $data['new_driver_mobile'],
                'license_number' => $data['new_driver_license'] ?? null,
                'status' => 'active',
            ]);
            $driverId = $driver->id;
        }

        $layout = !empty($data['seat_layout_id'])
            ? VehicleSeatLayout::findOrFail($data['seat_layout_id'])
            : $this->seatLayoutService->getOrCreateDefaultForCar($car);

        $driverSeats = (int) ($data['driver_seat_count'] ?? ($layout->driver_seats ?: 1));
        $registeredCap = (int) $data['registered_seating_capacity'];
        $passengerCap = isset($data['bookable_passenger_capacity'])
            ? (int) $data['bookable_passenger_capacity']
            : (int) $layout->passenger_capacity;

        if ($passengerCap > ($registeredCap - $driverSeats)) {
            $passengerCap = max(1, $registeredCap - $driverSeats);
        }

        $vehicle = PhysicalVehicle::create([
            'car_id' => $car->id,
            'registration_number' => strtoupper(trim($data['registration_number'])),
            'driver_id' => $driverId,
            'seat_layout_id' => $layout->id,
            'registered_seating_capacity' => $registeredCap,
            'bookable_passenger_capacity' => $passengerCap,
            'driver_seat_count' => $driverSeats,
            'daily_rides_enabled' => (bool) ($data['daily_rides_enabled'] ?? true),
            'status' => $data['status'] ?? 'active',
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Physical vehicle registered successfully.',
            'vehicle' => $vehicle->load(['car', 'driver', 'seatLayout']),
        ]);
    }

    /**
     * Update an existing physical vehicle.
     */
    public function update(Request $request, int $id)
    {
        $this->authorizeFleetOrDailyRides();
        $vehicle = PhysicalVehicle::findOrFail($id);

        $data = $request->validate([
            'registration_number' => [
                'required',
                'string',
                'max:40',
                Rule::unique('physical_vehicles', 'registration_number')->ignore($vehicle->id),
            ],
            'driver_id' => 'nullable|exists:daily_ride_drivers,id',
            'new_driver_name' => 'nullable|string|max:120',
            'new_driver_mobile' => 'nullable|string|max:20',
            'new_driver_license' => 'nullable|string|max:60',
            'seat_layout_id' => 'nullable|exists:vehicle_seat_layouts,id',
            'registered_seating_capacity' => 'required|integer|min:2|max:80',
            'bookable_passenger_capacity' => 'nullable|integer|min:1|max:79',
            'driver_seat_count' => 'nullable|integer|min:1|max:2',
            'daily_rides_enabled' => 'nullable|boolean',
            'status' => 'nullable|in:active,inactive',
            'notes' => 'nullable|string|max:500',
        ]);

        $driverId = $data['driver_id'] ?? null;
        if (!$driverId && !empty($data['new_driver_name']) && !empty($data['new_driver_mobile'])) {
            $driver = DailyRideDriver::create([
                'name' => $data['new_driver_name'],
                'mobile' => $data['new_driver_mobile'],
                'license_number' => $data['new_driver_license'] ?? null,
                'status' => 'active',
            ]);
            $driverId = $driver->id;
        }

        $layout = !empty($data['seat_layout_id'])
            ? VehicleSeatLayout::find($data['seat_layout_id'])
            : $vehicle->seatLayout;

        $driverSeats = (int) ($data['driver_seat_count'] ?? $vehicle->driver_seat_count);
        $registeredCap = (int) $data['registered_seating_capacity'];
        $passengerCap = isset($data['bookable_passenger_capacity'])
            ? (int) $data['bookable_passenger_capacity']
            : ($layout ? (int) $layout->passenger_capacity : max(1, $registeredCap - $driverSeats));

        if ($passengerCap > ($registeredCap - $driverSeats)) {
            $passengerCap = max(1, $registeredCap - $driverSeats);
        }

        $vehicle->update([
            'registration_number' => strtoupper(trim($data['registration_number'])),
            'driver_id' => $driverId,
            'seat_layout_id' => $layout?->id ?? $vehicle->seat_layout_id,
            'registered_seating_capacity' => $registeredCap,
            'bookable_passenger_capacity' => $passengerCap,
            'driver_seat_count' => $driverSeats,
            'daily_rides_enabled' => $request->has('daily_rides_enabled') ? (bool) $data['daily_rides_enabled'] : $vehicle->daily_rides_enabled,
            'status' => $data['status'] ?? $vehicle->status,
            'notes' => $data['notes'] ?? $vehicle->notes,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Physical vehicle updated successfully.',
            'vehicle' => $vehicle->fresh(['car', 'driver', 'seatLayout']),
        ]);
    }

    /**
     * Toggle active/inactive status of a physical vehicle.
     */
    public function toggleStatus(int $id)
    {
        $this->authorizeFleetOrDailyRides();
        $vehicle = PhysicalVehicle::findOrFail($id);
        $vehicle->update(['status' => $vehicle->status === 'active' ? 'inactive' : 'active']);

        return response()->json([
            'success' => true,
            'message' => 'Vehicle status updated.',
            'status' => $vehicle->status,
        ]);
    }

    /**
     * Delete physical vehicle if it has no trips/bookings.
     */
    public function destroy(int $id)
    {
        $this->authorizeFleetOrDailyRides();
        $vehicle = PhysicalVehicle::findOrFail($id);

        if ($vehicle->trips()->exists() || $vehicle->schedules()->exists()) {
            $vehicle->update(['status' => 'inactive', 'daily_rides_enabled' => false]);
            return response()->json([
                'success' => true,
                'message' => 'Vehicle has schedules/trips and was deactivated instead of deleted.',
            ]);
        }

        $vehicle->delete();
        return response()->json([
            'success' => true,
            'message' => 'Physical vehicle removed successfully.',
        ]);
    }

    /**
     * Get seat layout preset or saved layout for editing in the Dynamic Seat Layout Builder.
     */
    public function getLayout(Request $request)
    {
        $this->authorizeFleetOrDailyRides();

        $layoutId = $request->query('layout_id');
        $carId = $request->query('car_id');
        $vehicleId = $request->query('physical_vehicle_id');

        if ($layoutId) {
            $layout = VehicleSeatLayout::with('car')->findOrFail($layoutId);
            return response()->json(['success' => true, 'layout' => $layout]);
        }

        if ($vehicleId) {
            $vehicle = PhysicalVehicle::with(['seatLayout', 'car'])->findOrFail($vehicleId);
            $layout = $vehicle->seatLayout ?: $this->seatLayoutService->getOrCreateDefaultForCar($vehicle->car);
            return response()->json(['success' => true, 'layout' => $layout, 'vehicle' => $vehicle]);
        }

        if ($carId) {
            $car = Car::findOrFail($carId);
            $layout = $this->seatLayoutService->getOrCreateDefaultForCar($car);
            return response()->json(['success' => true, 'layout' => $layout, 'car' => $car]);
        }

        return response()->json(['success' => false, 'message' => 'Car or Layout ID is required.'], 422);
    }

    /**
     * Save or update a seat layout and optionally assign it to a physical vehicle.
     */
    public function saveLayout(Request $request)
    {
        $this->authorizeFleetOrDailyRides();

        $data = $request->validate([
            'layout_id' => 'nullable|exists:vehicle_seat_layouts,id',
            'car_id' => 'required|exists:car,id',
            'physical_vehicle_id' => 'nullable|exists:physical_vehicles,id',
            'name' => 'required|string|max:120',
            'rows' => 'required|integer|min:1|max:20',
            'cols' => 'required|integer|min:2|max:8',
            'driver_position' => 'required|in:right,left',
            'registered_capacity' => 'nullable|integer|min:2|max:80',
            'layout_json' => 'required|array|min:1',
            'is_default' => 'nullable|boolean',
        ]);

        $normalized = $this->seatLayoutService->normalizeAndValidateLayout(
            $data['layout_json'],
            (int) $data['rows'],
            (int) $data['cols'],
            $data['driver_position'],
            isset($data['registered_capacity']) ? (int) $data['registered_capacity'] : null
        );

        if (!empty($data['is_default'])) {
            VehicleSeatLayout::where('car_id', $data['car_id'])->update(['is_default' => false]);
        }

        if (!empty($data['layout_id'])) {
            $layout = VehicleSeatLayout::findOrFail($data['layout_id']);
            $layout->update([
                'name' => $data['name'],
                'rows' => $normalized['rows'],
                'cols' => $normalized['cols'],
                'driver_position' => $normalized['driver_position'],
                'registered_capacity' => $normalized['registered_capacity'],
                'passenger_capacity' => $normalized['passenger_capacity'],
                'driver_seats' => $normalized['driver_seats'],
                'layout_json' => $normalized['layout_json'],
                'is_default' => (bool) ($data['is_default'] ?? $layout->is_default),
            ]);
        } else {
            $layout = VehicleSeatLayout::create([
                'car_id' => $data['car_id'],
                'name' => $data['name'],
                'rows' => $normalized['rows'],
                'cols' => $normalized['cols'],
                'driver_position' => $normalized['driver_position'],
                'registered_capacity' => $normalized['registered_capacity'],
                'passenger_capacity' => $normalized['passenger_capacity'],
                'driver_seats' => $normalized['driver_seats'],
                'layout_json' => $normalized['layout_json'],
                'is_default' => (bool) ($data['is_default'] ?? false),
            ]);
        }

        if (!empty($data['physical_vehicle_id'])) {
            $vehicle = PhysicalVehicle::findOrFail($data['physical_vehicle_id']);
            $vehicle->update([
                'seat_layout_id' => $layout->id,
                'registered_seating_capacity' => $normalized['registered_capacity'],
                'bookable_passenger_capacity' => $normalized['passenger_capacity'],
                'driver_seat_count' => $normalized['driver_seats'],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Seat layout saved successfully.',
            'layout' => $layout->fresh(),
        ]);
    }
}
