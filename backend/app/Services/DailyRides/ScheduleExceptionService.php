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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ScheduleExceptionService
{
    public function __construct(
        protected ScheduleConflictService $conflictService,
        protected SeatLayoutService $seatLayoutService,
        protected TripGenerationService $tripGenerationService
    ) {
    }

    /**
     * Preview affected bookings before applying a trip vehicle/driver/time modification or cancellation.
     */
    public function previewAffectedPassengers(DailyRideTrip $trip, ?int $replacementVehicleId = null): array
    {
        $activeBookings = DailyRideBooking::with('passengers')
            ->where('trip_id', $trip->id)
            ->whereNotIn('booking_status', ['cancelled', 'expired'])
            ->get();

        $bookedSeats = $activeBookings->flatMap(fn($b) => $b->seat_numbers_json ?? [])->values()->all();
        $compatibility = [
            'compatible' => true,
            'warnings' => [],
            'missing_seats' => [],
        ];

        if ($replacementVehicleId) {
            $newVehicle = PhysicalVehicle::with(['seatLayout', 'car'])->findOrFail($replacementVehicleId);
            $newLayout = $newVehicle->seatLayout ?: $this->seatLayoutService->getOrCreateDefaultForCar($newVehicle->car);
            $newAvailableSeatNos = collect($newLayout->layout_json ?? [])
                ->where('type', 'seat')
                ->pluck('seat_no')
                ->map(fn($s) => strtoupper((string) $s))
                ->all();

            if (count($bookedSeats) > count($newAvailableSeatNos)) {
                $compatibility['compatible'] = false;
                $compatibility['warnings'][] = "Replacement vehicle has only " . count($newAvailableSeatNos) . " passenger seats, but " . count($bookedSeats) . " seats are already booked.";
            }

            $missing = array_values(array_diff($bookedSeats, $newAvailableSeatNos));
            if (!empty($missing)) {
                $compatibility['missing_seats'] = $missing;
                $compatibility['warnings'][] = "Booked seat number(s) " . implode(', ', $missing) . " do not match the replacement layout and will be auto-remapped if capacity allows.";
            }
        }

        return [
            'affected_bookings_count' => $activeBookings->count(),
            'affected_passengers_count' => $activeBookings->sum('passenger_count'),
            'booked_seats' => $bookedSeats,
            'passengers' => $activeBookings->flatMap(fn($b) => $b->passengers->map(fn($p) => [
                'booking_number' => $b->booking_number,
                'seat_number' => $p->seat_number,
                'passenger_name' => $p->passenger_name,
                'mobile' => $p->mobile,
                'payment_status' => $b->payment_status,
            ]))->values()->all(),
            'compatibility' => $compatibility,
        ];
    }

    /**
     * Edit a single trip (vehicle replacement, driver change, time change, or cancellation).
     * Never silently removes confirmed bookings.
     */
    public function modifySingleTrip(DailyRideTrip $trip, array $data): DailyRideTrip
    {
        $newVehicleId = (int) ($data['physical_vehicle_id'] ?? $trip->physical_vehicle_id);
        $newDriverId = array_key_exists('driver_id', $data) ? ($data['driver_id'] ? (int) $data['driver_id'] : null) : $trip->driver_id;
        $newDep = $data['departure_time'] ?? $trip->departure_time;
        $newArr = $data['arrival_time'] ?? $trip->arrival_time;
        $newStatus = $data['trip_status'] ?? $trip->trip_status;
        $reason = $data['reason'] ?? 'Trip updated by Admin';

        if ($newStatus !== 'cancelled') {
            $this->conflictService->validateSingleTripConflict($trip, $newVehicleId, $newDriverId, $newDep, $newArr);
        }

        return DB::transaction(function () use ($trip, $data, $newVehicleId, $newDriverId, $newDep, $newArr, $newStatus, $reason) {
            $trip = DailyRideTrip::lockForUpdate()->findOrFail($trip->id);
            $vehicleChanged = $newVehicleId !== (int) $trip->physical_vehicle_id;

            if ($vehicleChanged) {
                $preview = $this->previewAffectedPassengers($trip, $newVehicleId);
                if (!$preview['compatibility']['compatible']) {
                    throw new RuntimeException(implode(' ', $preview['compatibility']['warnings']));
                }

                $newVehicle = PhysicalVehicle::with(['seatLayout', 'car'])->findOrFail($newVehicleId);
                $newLayout = $newVehicle->seatLayout ?: $this->seatLayoutService->getOrCreateDefaultForCar($newVehicle->car);
                $this->migrateTripSeatsToLayout($trip, $newLayout->id, $newLayout->layout_json ?? []);

                $trip->car_id = $newVehicle->car_id;
                $trip->physical_vehicle_id = $newVehicle->id;
                $trip->seat_layout_id = $newLayout->id;
            }

            $trip->driver_id = $newDriverId;
            $trip->departure_time = $newDep;
            $trip->arrival_time = $newArr;
            $trip->fare_per_seat = $data['fare_per_seat'] ?? $trip->fare_per_seat;
            $trip->trip_status = $newStatus;
            if (array_key_exists('online_booking_enabled', $data)) {
                $trip->online_booking_enabled = (bool) $data['online_booking_enabled'];
            }
            $trip->is_custom_modified = true;
            $trip->notes = $data['notes'] ?? $trip->notes;
            $trip->save();

            // Record exception against parent schedule if linked
            if ($trip->schedule_id) {
                $action = $newStatus === 'cancelled'
                    ? 'cancelled'
                    : ($vehicleChanged ? 'override_vehicle' : ($newDriverId !== $trip->schedule?->driver_id ? 'override_driver' : 'override_time'));

                DailyRideScheduleException::updateOrCreate(
                    [
                        'schedule_id' => $trip->schedule_id,
                        'exception_date' => Carbon::parse($trip->journey_date)->toDateString(),
                    ],
                    [
                        'action' => $action,
                        'replacement_vehicle_id' => $newVehicleId,
                        'replacement_driver_id' => $newDriverId,
                        'override_departure_time' => $newDep,
                        'override_arrival_time' => $newArr,
                        'reason' => $reason,
                        'affected_bookings_count' => $trip->bookings()->whereNotIn('booking_status', ['cancelled', 'expired'])->count(),
                        'created_by' => auth()->id(),
                    ]
                );
            }

            $trip->refreshCounters();

            // Notify affected passengers (log/hook for SMS/WhatsApp/FCM integration)
            $this->notifyAffectedCustomers($trip, $reason);

            DailyRideAuditLog::record(
                'trip',
                $trip->id,
                'trip_modified',
                "Trip {$trip->trip_code} modified ({$reason}).",
                ['vehicle_id' => $newVehicleId, 'driver_id' => $newDriverId, 'status' => $newStatus]
            );

            return $trip->fresh(['route', 'physicalVehicle.car', 'driver', 'seats']);
        });
    }

    /**
     * Skip a specific date on a recurring schedule (cancels unbooked trip or marks exception).
     */
    public function skipScheduleDate(DailyRideSchedule $schedule, string $dateStr, ?string $reason = null): array
    {
        return DB::transaction(function () use ($schedule, $dateStr, $reason) {
            $trip = DailyRideTrip::where('schedule_id', $schedule->id)
                ->whereDate('journey_date', $dateStr)
                ->first();

            $affectedCount = 0;
            if ($trip) {
                $affectedCount = $trip->bookings()->whereNotIn('booking_status', ['cancelled', 'expired'])->count();
                $trip->update(['trip_status' => 'cancelled', 'is_custom_modified' => true, 'notes' => $reason]);
                $this->notifyAffectedCustomers($trip, $reason ?: "Trip skipped for {$dateStr}");
            }

            $exception = DailyRideScheduleException::updateOrCreate(
                ['schedule_id' => $schedule->id, 'exception_date' => $dateStr],
                [
                    'action' => 'skip',
                    'reason' => $reason ?: 'Skipped by Admin',
                    'affected_bookings_count' => $affectedCount,
                    'created_by' => auth()->id(),
                ]
            );

            DailyRideAuditLog::record(
                'schedule',
                $schedule->id,
                'date_skipped',
                "Skipped date {$dateStr} on schedule {$schedule->schedule_code}. Affected bookings: {$affectedCount}."
            );

            return ['exception' => $exception, 'affected_bookings' => $affectedCount];
        });
    }

    /**
     * Update future scheduled trips (unbooked or preserving existing bookings) after editing a schedule.
     */
    public function propagateScheduleUpdateToFutureTrips(DailyRideSchedule $schedule): int
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $today = Carbon::now($tz)->toDateString();

        $futureTrips = DailyRideTrip::where('schedule_id', $schedule->id)
            ->whereDate('journey_date', '>=', $today)
            ->whereIn('trip_status', ['scheduled', 'ready_for_departure'])
            ->where('is_custom_modified', false)
            ->get();

        $updated = 0;
        foreach ($futureTrips as $trip) {
            $hasBookings = $trip->bookings()->whereNotIn('booking_status', ['cancelled', 'expired'])->exists();
            if ($hasBookings && (int) $trip->physical_vehicle_id !== (int) $schedule->physical_vehicle_id) {
                // Preserve existing confirmed passenger seats by validating layout compatibility
                $preview = $this->previewAffectedPassengers($trip, $schedule->physical_vehicle_id);
                if (!$preview['compatibility']['compatible']) {
                    continue;
                }
                $newVehicle = PhysicalVehicle::with(['seatLayout', 'car'])->findOrFail($schedule->physical_vehicle_id);
                $newLayout = $newVehicle->seatLayout ?: $this->seatLayoutService->getOrCreateDefaultForCar($newVehicle->car);
                $this->migrateTripSeatsToLayout($trip, $newLayout->id, $newLayout->layout_json ?? []);
                $trip->car_id = $newVehicle->car_id;
                $trip->physical_vehicle_id = $newVehicle->id;
                $trip->seat_layout_id = $newLayout->id;
            } elseif (!$hasBookings) {
                $trip->car_id = $schedule->car_id;
                $trip->physical_vehicle_id = $schedule->physical_vehicle_id;
            }

            $trip->driver_id = $schedule->driver_id;
            $trip->departure_time = $schedule->departure_time;
            $trip->arrival_time = $schedule->arrival_time;
            $trip->fare_per_seat = $schedule->fare_per_seat;
            $trip->booking_cutoff_minutes = $schedule->booking_cutoff_minutes;
            $trip->online_booking_enabled = $schedule->online_booking_enabled;
            $trip->save();
            $trip->refreshCounters();
            $updated++;
        }

        // Also generate any newly eligible future dates in window
        if ($schedule->status === 'active') {
            $this->tripGenerationService->generateForSchedule($schedule);
        }

        return $updated;
    }

    private function migrateTripSeatsToLayout(DailyRideTrip $trip, int $layoutId, array $cells): void
    {
        $existingSeats = DailyRideTripSeat::where('trip_id', $trip->id)->get()->keyBy('seat_number');
        $bookedOrHeld = $existingSeats->filter(fn($s) => in_array($s->status, ['booked', 'held'], true));

        $targetSeatCells = collect($cells)->filter(fn($c) => in_array($c['type'] ?? '', ['seat', 'disabled'], true))->values();
        $activeTargetNos = $targetSeatCells->where('type', 'seat')->pluck('seat_no')->map(fn($s) => strtoupper((string) $s))->values()->all();

        // Map existing booked/held seats: preserve exact seat_no if present in new layout, else remap sequentially
        $usedNewNos = [];
        $remapped = [];
        $unmatchedOld = [];

        foreach ($bookedOrHeld as $oldSeat) {
            $no = strtoupper($oldSeat->seat_number);
            if (in_array($no, $activeTargetNos, true) && !in_array($no, $usedNewNos, true)) {
                $usedNewNos[] = $no;
                $remapped[$no] = $oldSeat;
            } else {
                $unmatchedOld[] = $oldSeat;
            }
        }

        $freeTargetNos = array_values(array_diff($activeTargetNos, $usedNewNos));
        foreach ($unmatchedOld as $idx => $oldSeat) {
            $targetNo = $freeTargetNos[$idx] ?? null;
            if (!$targetNo) {
                throw new RuntimeException('Insufficient compatible seats in replacement vehicle layout.');
            }
            $remapped[$targetNo] = $oldSeat;
            // Update booking & passenger seat number if remapped
            if ($oldSeat->passenger) {
                $oldSeat->passenger->update(['seat_number' => $targetNo]);
            }
            if ($oldSeat->booking) {
                $newList = array_map(
                    fn($sn) => strtoupper((string) $sn) === strtoupper($oldSeat->seat_number) ? $targetNo : $sn,
                    $oldSeat->booking->seat_numbers_json ?? []
                );
                $oldSeat->booking->update(['seat_numbers_json' => $newList]);
            }
        }

        DailyRideTripSeat::where('trip_id', $trip->id)->delete();

        $now = now();
        $inserts = [];
        foreach ($targetSeatCells as $cell) {
            $seatNo = strtoupper((string) $cell['seat_no']);
            $isDisabled = ($cell['type'] ?? '') === 'disabled' || !empty($cell['is_disabled']);
            $preserved = $remapped[$seatNo] ?? null;

            $inserts[] = [
                'trip_id' => $trip->id,
                'seat_number' => $seatNo,
                'row_index' => (int) ($cell['row'] ?? 0),
                'col_index' => (int) ($cell['col'] ?? 0),
                'seat_section' => in_array($cell['section'] ?? '', ['front', 'middle', 'rear']) ? $cell['section'] : 'middle',
                'status' => $preserved ? $preserved->status : ($isDisabled ? 'disabled' : 'available'),
                'hold_token' => $preserved?->hold_token,
                'hold_expires_at' => $preserved?->hold_expires_at,
                'booking_id' => $preserved?->booking_id,
                'passenger_id' => $preserved?->passenger_id,
                'from_stop_seq' => $preserved?->from_stop_seq,
                'to_stop_seq' => $preserved?->to_stop_seq,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (!empty($inserts)) {
            DailyRideTripSeat::insert($inserts);
        }
    }

    private function notifyAffectedCustomers(DailyRideTrip $trip, string $reason): void
    {
        $bookings = DailyRideBooking::where('trip_id', $trip->id)
            ->whereNotIn('booking_status', ['cancelled', 'expired'])
            ->get();

        foreach ($bookings as $booking) {
            Log::info("DailyRide notification queued for {$booking->customer_mobile} ({$booking->booking_number}): {$reason}");
            DailyRideAuditLog::record(
                'booking',
                $booking->id,
                'customer_notified',
                "Notification logged for {$booking->customer_name} ({$booking->customer_mobile}): {$reason}"
            );
        }
    }
}
