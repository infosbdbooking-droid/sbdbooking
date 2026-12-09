<?php

namespace App\Services\DailyRides;

use App\Models\CabOrder;
use App\Models\DailyRideDriver;
use App\Models\DailyRideRoute;
use App\Models\DailyRideSchedule;
use App\Models\DailyRideTrip;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ScheduleConflictService
{
    /**
     * Validate turnaround buffer, travel duration, vehicle overlap, driver overlap,
     * and existing full-cab booking conflicts before saving a schedule.
     */
    public function validateSchedulePayload(array $data, ?int $ignoreScheduleId = null): void
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $turnaround = (int) config('daily_rides.default_turnaround_minutes', 15);

        $route = DailyRideRoute::findOrFail($data['route_id']);
        $depMinutes = $this->timeToMinutes($data['departure_time']);
        $arrMinutes = $this->timeToMinutes($data['arrival_time']);

        if ($arrMinutes <= $depMinutes) {
            throw ValidationException::withMessages([
                'arrival_time' => ['Arrival time must be later than departure time on the same service day.'],
            ]);
        }

        $actualDuration = $arrMinutes - $depMinutes;
        $minExpectedDuration = max(10, (int) round($route->estimated_duration_minutes * 0.5));
        if ($actualDuration < $minExpectedDuration) {
            throw ValidationException::withMessages([
                'arrival_time' => ["Trip duration ({$actualDuration} mins) is too short for route {$route->route_name} (estimated {$route->estimated_duration_minutes} mins)."],
            ]);
        }

        $startDate = Carbon::parse($data['start_date'], $tz)->startOfDay();
        $endDate = !empty($data['no_end_date']) || empty($data['end_date'])
            ? null
            : Carbon::parse($data['end_date'], $tz)->startOfDay();

        if ($endDate && $endDate->lt($startDate)) {
            throw ValidationException::withMessages([
                'end_date' => ['End date must be on or after the start date.'],
            ]);
        }

        $newFreq = $data['frequency'];
        $newWeekdays = array_map('intval', $data['weekdays'] ?? []);
        if ($newFreq === 'weekly' && empty($newWeekdays)) {
            throw ValidationException::withMessages([
                'weekdays' => ['Select at least one weekday (Mon–Sun) for a weekly schedule.'],
            ]);
        }

        $windowStart = $depMinutes - $turnaround;
        $windowEnd = $arrMinutes + $turnaround;

        // 1. Check overlapping active/paused schedules on same physical vehicle or driver
        $candidateSchedules = DailyRideSchedule::with('days', 'route')
            ->where('status', '!=', 'inactive')
            ->when($ignoreScheduleId, fn($q) => $q->where('id', '!=', $ignoreScheduleId))
            ->where(function ($q) use ($data) {
                $q->where('physical_vehicle_id', $data['physical_vehicle_id']);
                if (!empty($data['driver_id'])) {
                    $q->orWhere('driver_id', $data['driver_id']);
                }
            })
            ->get();

        foreach ($candidateSchedules as $existing) {
            $exStart = Carbon::parse(
                $existing->start_date instanceof \Carbon\CarbonInterface ? $existing->start_date->format('Y-m-d') : $existing->start_date,
                $tz
            )->startOfDay();
            $exEnd = ($existing->no_end_date || !$existing->end_date)
                ? null
                : Carbon::parse(
                    $existing->end_date instanceof \Carbon\CarbonInterface ? $existing->end_date->format('Y-m-d') : $existing->end_date,
                    $tz
                )->startOfDay();

            if (!$this->dateRangesOverlap($startDate, $endDate, $exStart, $exEnd)) {
                continue;
            }

            if (!$this->frequenciesOverlap($newFreq, $startDate, $newWeekdays, $existing)) {
                continue;
            }

            $exDep = $this->timeToMinutes($existing->departure_time);
            $exArr = $this->timeToMinutes($existing->arrival_time);

            if ($this->intervalsOverlap($windowStart, $windowEnd, $exDep, $exArr)) {
                $depFormatted = substr($existing->departure_time, 0, 5);
                $arrFormatted = substr($existing->arrival_time, 0, 5);
                if ((int) $existing->physical_vehicle_id === (int) $data['physical_vehicle_id']) {
                    throw ValidationException::withMessages([
                        'physical_vehicle_id' => [
                            "Vehicle conflict with schedule {$existing->schedule_code} ({$depFormatted}–{$arrFormatted}, including {$turnaround} min turnaround buffer).",
                        ],
                    ]);
                }
                if (!empty($data['driver_id']) && (int) $existing->driver_id === (int) $data['driver_id']) {
                    throw ValidationException::withMessages([
                        'driver_id' => [
                            "Driver conflict with schedule {$existing->schedule_code} ({$depFormatted}–{$arrFormatted}, including {$turnaround} min turnaround buffer).",
                        ],
                    ]);
                }
            }
        }

        // 2. Check existing standalone or modified daily_ride_trips within the upcoming 30-day window
        $checkEnd = $endDate ? min($endDate, $startDate->copy()->addDays(30)) : $startDate->copy()->addDays(30);
        $trips = DailyRideTrip::whereBetween('journey_date', [$startDate->toDateString(), $checkEnd->toDateString()])
            ->where('trip_status', '!=', 'cancelled')
            ->when($ignoreScheduleId, fn($q) => $q->where(function ($sub) use ($ignoreScheduleId) {
                $sub->whereNull('schedule_id')->orWhere('schedule_id', '!=', $ignoreScheduleId);
            }))
            ->where(function ($q) use ($data) {
                $q->where('physical_vehicle_id', $data['physical_vehicle_id']);
                if (!empty($data['driver_id'])) {
                    $q->orWhere('driver_id', $data['driver_id']);
                }
            })
            ->get();

        foreach ($trips as $trip) {
            $tripDate = Carbon::parse(
                $trip->journey_date instanceof \Carbon\CarbonInterface ? $trip->journey_date->format('Y-m-d') : $trip->journey_date,
                $tz
            )->startOfDay();
            if (!$this->dateMatchesPattern($tripDate, $newFreq, $startDate, $newWeekdays)) {
                continue;
            }
            $tDep = $this->timeToMinutes($trip->departure_time);
            $tArr = $this->timeToMinutes($trip->arrival_time);
            if ($this->intervalsOverlap($windowStart, $windowEnd, $tDep, $tArr)) {
                $field = ((int) $trip->physical_vehicle_id === (int) $data['physical_vehicle_id'])
                    ? 'physical_vehicle_id'
                    : 'driver_id';
                throw ValidationException::withMessages([
                    $field => [
                        "Conflict on {$tripDate->toDateString()} with existing trip {$trip->trip_code} (" . substr($trip->departure_time, 0, 5) . "–" . substr($trip->arrival_time, 0, 5) . ").",
                    ],
                ]);
            }
        }

        // 3. Check conflicts with existing full-cab bookings (cab_orders) when physical vehicle or driver is linked
        $this->checkCabOrderConflicts($data, $startDate, $checkEnd, $newFreq, $newWeekdays, $windowStart, $windowEnd);
    }

    /**
     * Validate a single-trip vehicle or driver replacement/time change against overlapping trips & cab orders.
     */
    public function validateSingleTripConflict(
        DailyRideTrip $trip,
        int $vehicleId,
        ?int $driverId,
        string $departureTime,
        string $arrivalTime
    ): void {
        $turnaround = (int) config('daily_rides.default_turnaround_minutes', 15);
        $depMinutes = $this->timeToMinutes($departureTime);
        $arrMinutes = $this->timeToMinutes($arrivalTime);

        if ($arrMinutes <= $depMinutes) {
            throw ValidationException::withMessages([
                'arrival_time' => ['Arrival time must be later than departure time.'],
            ]);
        }

        $windowStart = $depMinutes - $turnaround;
        $windowEnd = $arrMinutes + $turnaround;
        $dateStr = Carbon::parse($trip->journey_date)->toDateString();

        $overlapping = DailyRideTrip::whereDate('journey_date', $dateStr)
            ->where('id', '!=', $trip->id)
            ->where('trip_status', '!=', 'cancelled')
            ->where(function ($q) use ($vehicleId, $driverId) {
                $q->where('physical_vehicle_id', $vehicleId);
                if ($driverId) {
                    $q->orWhere('driver_id', $driverId);
                }
            })
            ->get();

        foreach ($overlapping as $other) {
            if ($this->intervalsOverlap($windowStart, $windowEnd, $this->timeToMinutes($other->departure_time), $this->timeToMinutes($other->arrival_time))) {
                $field = ((int) $other->physical_vehicle_id === $vehicleId) ? 'physical_vehicle_id' : 'driver_id';
                throw ValidationException::withMessages([
                    $field => ["Overlaps with trip {$other->trip_code} on {$dateStr} (" . substr($other->departure_time, 0, 5) . "–" . substr($other->arrival_time, 0, 5) . ")."],
                ]);
            }
        }

        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $d = Carbon::parse($dateStr, $tz);
        $this->checkCabOrderConflicts(
            ['physical_vehicle_id' => $vehicleId, 'driver_id' => $driverId],
            $d,
            $d,
            'one_time',
            [],
            $windowStart,
            $windowEnd
        );
    }

    private function checkCabOrderConflicts(
        array $data,
        Carbon $rangeStart,
        Carbon $rangeEnd,
        string $freq,
        array $weekdays,
        int $windowStart,
        int $windowEnd
    ): void {
        $driver = !empty($data['driver_id']) ? DailyRideDriver::find($data['driver_id']) : null;

        $cabOrders = CabOrder::whereNotIn('booking_status', ['cancelled', 'completed'])
            ->whereDate('pickup_date', '<=', $rangeEnd->toDateString())
            ->where(function ($q) use ($rangeStart) {
                $q->whereDate('return_date', '>=', $rangeStart->toDateString())
                    ->orWhere(function ($sub) use ($rangeStart) {
                        $sub->whereNull('return_date')->whereDate('pickup_date', '>=', $rangeStart->toDateString());
                    });
            })
            ->where(function ($q) use ($data, $driver) {
                $q->where('physical_vehicle_id', $data['physical_vehicle_id']);
                if ($driver) {
                    if ($driver->user_id) {
                        $q->orWhere('driver_id', $driver->user_id);
                    }
                    if ($driver->mobile) {
                        $q->orWhere('driver_mobile', $driver->mobile);
                    }
                }
            })
            ->get();

        foreach ($cabOrders as $order) {
            $orderStart = Carbon::parse($order->pickup_date);
            $orderEnd = $order->return_date ? Carbon::parse($order->return_date) : $orderStart->copy();

            $cursor = $orderStart->copy()->max($rangeStart);
            $limit = $orderEnd->copy()->min($rangeEnd);

            while ($cursor->lte($limit)) {
                if ($this->dateMatchesPattern($cursor, $freq, $rangeStart, $weekdays)) {
                    [$oStart, $oEnd] = $this->parseCabOrderTimeWindow($order->pickup_time);
                    if ($this->intervalsOverlap($windowStart, $windowEnd, $oStart, $oEnd)) {
                        $field = ((int) $order->physical_vehicle_id === (int) $data['physical_vehicle_id'])
                            ? 'physical_vehicle_id'
                            : 'driver_id';
                        throw ValidationException::withMessages([
                            $field => [
                                "Conflicts with full-cab booking #{$order->order_number} on {$cursor->toDateString()} ({$order->pickup_time}).",
                            ],
                        ]);
                    }
                }
                $cursor->addDay();
            }
        }
    }

    private function parseCabOrderTimeWindow(?string $slot): array
    {
        if (!$slot) {
            return [0, 1440];
        }
        $parts = explode(' to ', $slot);
        if (count($parts) === 2) {
            $s = $this->parse12hToMinutes(trim($parts[0]));
            $e = $this->parse12hToMinutes(trim($parts[1]));
            if ($e <= $s) {
                $e = min(1440, $s + 180);
            }
            return [$s, $e];
        }
        $s = $this->parse12hToMinutes(trim($slot));
        return [$s, min(1440, $s + 120)];
    }

    private function parse12hToMinutes(string $timeStr): int
    {
        try {
            $dt = Carbon::parse($timeStr);
            return ($dt->hour * 60) + $dt->minute;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function timeToMinutes(string $time): int
    {
        $parts = explode(':', trim($time));
        return ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0);
    }

    private function intervalsOverlap(int $s1, int $e1, int $s2, int $e2): bool
    {
        return $s1 < $e2 && $e1 > $s2;
    }

    private function dateRangesOverlap(Carbon $s1, ?Carbon $e1, Carbon $s2, ?Carbon $e2): bool
    {
        if ($e1 && $e1->lt($s2)) {
            return false;
        }
        if ($e2 && $e2->lt($s1)) {
            return false;
        }
        return true;
    }

    private function frequenciesOverlap(string $f1, Carbon $s1, array $w1, DailyRideSchedule $existing): bool
    {
        $f2 = $existing->frequency;
        $w2 = $existing->days->pluck('weekday')->map(fn($w) => (int) $w)->toArray();

        if ($f1 === 'one_time') {
            $exStart = Carbon::parse(
                $existing->start_date instanceof \Carbon\CarbonInterface ? $existing->start_date->format('Y-m-d') : $existing->start_date,
                $s1->getTimezone()
            )->startOfDay();
            return $this->dateMatchesPattern($s1, $f2, $exStart, $w2);
        }
        if ($f2 === 'one_time') {
            $exStart = Carbon::parse(
                $existing->start_date instanceof \Carbon\CarbonInterface ? $existing->start_date->format('Y-m-d') : $existing->start_date,
                $s1->getTimezone()
            )->startOfDay();
            return $this->dateMatchesPattern($exStart, $f1, $s1, $w1);
        }
        if ($f1 === 'daily' || $f2 === 'daily') {
            return true;
        }
        return count(array_intersect($w1, $w2)) > 0;
    }

    private function dateMatchesPattern(Carbon $date, string $freq, Carbon $startDate, array $weekdays): bool
    {
        if ($date->lt($startDate->copy()->startOfDay())) {
            return false;
        }
        if ($freq === 'one_time') {
            return $date->isSameDay($startDate);
        }
        if ($freq === 'daily') {
            return true;
        }
        return in_array($date->dayOfWeekIso, $weekdays, true);
    }
}
