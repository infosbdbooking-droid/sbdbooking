<?php

namespace App\Services\DailyRides;

use App\Models\DailyRideAuditLog;
use App\Models\DailyRideBooking;
use App\Models\DailyRideSchedule;
use App\Models\DailyRideScheduleException;
use App\Models\DailyRideTrip;
use App\Models\DailyRideTripSeat;
use App\Models\PhysicalVehicle;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class TripGenerationService
{
    public function __construct(protected SeatLayoutService $seatLayoutService)
    {
    }

    /**
     * Generate date-wise trips for all active schedules across the rolling advance booking window.
     */
    public function generateAllActiveSchedules(?int $windowDays = null): array
    {
        $schedules = DailyRideSchedule::with(['days', 'physicalVehicle.seatLayout', 'car'])
            ->where('status', 'active')
            ->get();

        $totalCreated = 0;
        $totalSkipped = 0;
        $errors = [];

        foreach ($schedules as $schedule) {
            try {
                $res = $this->generateForSchedule($schedule, $windowDays);
                $totalCreated += $res['created'];
                $totalSkipped += $res['skipped'];
            } catch (\Throwable $e) {
                $errors[] = "Schedule {$schedule->schedule_code}: " . $e->getMessage();
            }
        }

        return [
            'created' => $totalCreated,
            'skipped' => $totalSkipped,
            'errors' => $errors,
        ];
    }

    /**
     * Idempotently generate trips for a single schedule across its eligible dates.
     */
    public function generateForSchedule(DailyRideSchedule $schedule, ?int $overrideWindowDays = null): array
    {
        if ($schedule->status !== 'active') {
            return ['created' => 0, 'skipped' => 0];
        }

        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $defaultWindow = (int) config('daily_rides.advance_booking_window_days', 30);
        $windowDays = max(1, $overrideWindowDays ?? ($schedule->advance_window_days ?: $defaultWindow));

        $today = Carbon::now($tz)->startOfDay();
        $scheduleStart = Carbon::parse(
            $schedule->start_date instanceof \Carbon\CarbonInterface ? $schedule->start_date->format('Y-m-d') : $schedule->start_date,
            $tz
        )->startOfDay();
        $fromDate = $scheduleStart->gt($today) ? $scheduleStart->copy() : $today->copy();

        $windowEnd = $today->copy()->addDays($windowDays - 1)->startOfDay();
        if (!$schedule->no_end_date && $schedule->end_date) {
            $scheduleEnd = Carbon::parse(
                $schedule->end_date instanceof \Carbon\CarbonInterface ? $schedule->end_date->format('Y-m-d') : $schedule->end_date,
                $tz
            )->startOfDay();
            $toDate = $scheduleEnd->lt($windowEnd) ? $scheduleEnd->copy() : $windowEnd->copy();
        } else {
            $toDate = $windowEnd->copy();
        }

        if ($schedule->frequency === 'one_time') {
            $fromDate = $scheduleStart->copy();
            $toDate = $scheduleStart->copy();
            if ($toDate->lt($today)) {
                return ['created' => 0, 'skipped' => 0];
            }
        }

        if ($fromDate->gt($toDate)) {
            return ['created' => 0, 'skipped' => 0];
        }

        $allowedWeekdays = $schedule->days()->pluck('weekday')->map(fn($w) => (int) $w)->toArray();
        $exceptions = DailyRideScheduleException::where('schedule_id', $schedule->id)
            ->whereBetween('exception_date', [$fromDate->toDateString(), $toDate->toDateString()])
            ->get()
            ->keyBy(fn($e) => Carbon::parse($e->exception_date)->toDateString());

        $created = 0;
        $skipped = 0;
        $cursor = $fromDate->copy();

        while ($cursor->lte($toDate)) {
            $dateStr = $cursor->toDateString();

            $eligible = match ($schedule->frequency) {
                'daily' => true,
                'one_time' => $cursor->isSameDay($scheduleStart),
                'weekly' => in_array($cursor->dayOfWeekIso, $allowedWeekdays, true),
                default => false,
            };

            if (!$eligible) {
                $cursor->addDay();
                continue;
            }

            $exception = $exceptions->get($dateStr);
            if ($exception && in_array($exception->action, ['skip', 'cancelled'], true)) {
                $skipped++;
                $cursor->addDay();
                continue;
            }

            // Idempotency check: never recreate or overwrite existing date-wise trip
            $exists = DailyRideTrip::where('schedule_id', $schedule->id)
                ->whereDate('journey_date', $dateStr)
                ->exists();

            if ($exists) {
                $skipped++;
                $cursor->addDay();
                continue;
            }

            try {
                $this->createTripForDate($schedule, $dateStr, $exception);
                $created++;
            } catch (QueryException $e) {
                // Unique constraint fallback in case of concurrent cron workers
                if ((string) ($e->errorInfo[1] ?? '') === '1062') {
                    $skipped++;
                } else {
                    throw $e;
                }
            }

            $cursor->addDay();
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Create a single trip and initialize its independent seat inventory from the vehicle seat layout.
     */
    public function createTripForDate(
        DailyRideSchedule $schedule,
        string $dateStr,
        ?DailyRideScheduleException $exception = null
    ): DailyRideTrip {
        return DB::transaction(function () use ($schedule, $dateStr, $exception) {
            $vehicleId = ($exception && $exception->replacement_vehicle_id)
                ? $exception->replacement_vehicle_id
                : $schedule->physical_vehicle_id;

            $driverId = ($exception && $exception->replacement_driver_id)
                ? $exception->replacement_driver_id
                : $schedule->driver_id;

            $depTime = ($exception && $exception->override_departure_time)
                ? $exception->override_departure_time
                : $schedule->departure_time;

            $arrTime = ($exception && $exception->override_arrival_time)
                ? $exception->override_arrival_time
                : $schedule->arrival_time;

            $vehicle = PhysicalVehicle::with(['seatLayout', 'car'])->findOrFail($vehicleId);
            $layout = $vehicle->seatLayout ?: $this->seatLayoutService->getOrCreateDefaultForCar($vehicle->car);

            $seatCells = array_values(array_filter(
                $layout->layout_json ?? [],
                fn($c) => in_array($c['type'] ?? '', ['seat', 'disabled'], true)
            ));

            $activeSeatsCount = count(array_filter($seatCells, fn($c) => ($c['type'] ?? '') === 'seat'));
            $passengerSeats = $activeSeatsCount > 0 ? $activeSeatsCount : (int) $vehicle->bookable_passenger_capacity;

            $trip = DailyRideTrip::create([
                'trip_code' => DailyRideTrip::generateTripCode(),
                'schedule_id' => $schedule->id,
                'route_id' => $schedule->route_id,
                'car_id' => $vehicle->car_id,
                'physical_vehicle_id' => $vehicle->id,
                'driver_id' => $driverId,
                'seat_layout_id' => $layout->id,
                'journey_date' => $dateStr,
                'departure_time' => $depTime,
                'arrival_time' => $arrTime,
                'fare_per_seat' => $schedule->fare_per_seat,
                'booking_cutoff_minutes' => $schedule->booking_cutoff_minutes,
                'total_passenger_seats' => $passengerSeats,
                'booked_seats_count' => 0,
                'held_seats_count' => 0,
                'available_seats_count' => $passengerSeats,
                'revenue_amount' => 0,
                'trip_status' => 'scheduled',
                'online_booking_enabled' => $schedule->online_booking_enabled,
                'is_custom_modified' => (bool) $exception,
            ]);

            $now = now();
            $seatRows = [];
            foreach ($seatCells as $cell) {
                $isDisabled = ($cell['type'] ?? '') === 'disabled' || !empty($cell['is_disabled']);
                $seatRows[] = [
                    'trip_id' => $trip->id,
                    'seat_number' => strtoupper((string) $cell['seat_no']),
                    'row_index' => (int) ($cell['row'] ?? 0),
                    'col_index' => (int) ($cell['col'] ?? 0),
                    'seat_section' => in_array($cell['section'] ?? '', ['front', 'middle', 'rear']) ? $cell['section'] : 'middle',
                    'status' => $isDisabled ? 'disabled' : 'available',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($seatRows)) {
                DailyRideTripSeat::insert($seatRows);
            }

            DailyRideAuditLog::record(
                'trip',
                $trip->id,
                'trip_generated',
                "Generated trip {$trip->trip_code} for {$dateStr} from schedule {$schedule->schedule_code}.",
                ['schedule_id' => $schedule->id, 'journey_date' => $dateStr]
            );

            return $trip;
        });
    }

    /**
     * Release expired temporary seat holds and mark matching pending bookings as expired.
     */
    public function releaseExpiredHolds(?int $tripId = null): int
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $nowIst = Carbon::now($tz);

        return DB::transaction(function () use ($tripId, $nowIst) {
            $query = DailyRideTripSeat::where('status', 'held')
                ->whereNotNull('hold_expires_at')
                ->where('hold_expires_at', '<=', $nowIst->copy()->setTimezone(config('app.timezone', 'UTC')));

            if ($tripId) {
                $query->where('trip_id', $tripId);
            }

            $expiredSeats = $query->lockForUpdate()->get();
            if ($expiredSeats->isEmpty()) {
                return 0;
            }

            $affectedTripIds = $expiredSeats->pluck('trip_id')->unique()->values()->all();
            $expiredTokens = $expiredSeats->pluck('hold_token')->filter()->unique()->values()->all();

            DailyRideTripSeat::whereIn('id', $expiredSeats->pluck('id'))
                ->update([
                    'status' => 'available',
                    'hold_token' => null,
                    'hold_expires_at' => null,
                    'booking_id' => null,
                    'passenger_id' => null,
                ]);

            if (!empty($expiredTokens)) {
                DailyRideBooking::whereIn('hold_token', $expiredTokens)
                    ->where('booking_status', 'pending')
                    ->where('payment_status', '!=', 'paid')
                    ->update(['booking_status' => 'expired']);
            }

            foreach ($affectedTripIds as $tId) {
                $trip = DailyRideTrip::find($tId);
                if ($trip) {
                    $trip->refreshCounters();
                }
            }

            return $expiredSeats->count();
        });
    }
}
