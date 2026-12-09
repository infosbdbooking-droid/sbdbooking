<?php

namespace App\Services\DailyRides;

use App\Models\Customer;
use App\Models\DailyRideAuditLog;
use App\Models\DailyRideBooking;
use App\Models\DailyRideBookingPassenger;
use App\Models\DailyRidePayment;
use App\Models\DailyRideRouteStop;
use App\Models\DailyRideTrip;
use App\Models\DailyRideTripSeat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class SeatBookingService
{
    public function __construct(protected TripGenerationService $tripGenerationService)
    {
    }

    /**
     * Temporarily hold one or more seats on a trip using pessimistic row locking.
     */
    public function holdSeats(int $tripId, array $seatNumbers, ?int $holdMinutes = null, bool $enforceOnlineRules = true): array
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $holdMinutes = max(1, $holdMinutes ?? (int) config('daily_rides.seat_hold_minutes', 5));
        $seatNumbers = array_values(array_unique(array_map(fn($s) => strtoupper(trim((string) $s)), $seatNumbers)));

        if (empty($seatNumbers)) {
            throw new RuntimeException('Please select at least one seat.');
        }

        // Release expired holds first so freed seats are immediately claimable
        $this->tripGenerationService->releaseExpiredHolds($tripId);

        return DB::transaction(function () use ($tripId, $seatNumbers, $holdMinutes, $enforceOnlineRules, $tz) {
            $trip = DailyRideTrip::lockForUpdate()->findOrFail($tripId);
            $this->assertTripBookable($trip, $enforceOnlineRules, $tz);

            $seats = DailyRideTripSeat::where('trip_id', $trip->id)
                ->whereIn('seat_number', $seatNumbers)
                ->lockForUpdate()
                ->get();

            if ($seats->count() !== count($seatNumbers)) {
                throw new RuntimeException('One or more selected seats do not exist on this trip.');
            }

            $unavailable = $seats->filter(fn($s) => $s->status !== 'available')->pluck('seat_number')->all();
            if (!empty($unavailable)) {
                throw new RuntimeException('Seats already taken or unavailable: ' . implode(', ', $unavailable));
            }

            $holdToken = 'HOLD-' . Str::upper(Str::random(16));
            $expiresIst = Carbon::now($tz)->addMinutes($holdMinutes);
            $expiresDb = $expiresIst->copy()->setTimezone(config('app.timezone', 'UTC'));

            DailyRideTripSeat::whereIn('id', $seats->pluck('id'))->update([
                'status' => 'held',
                'hold_token' => $holdToken,
                'hold_expires_at' => $expiresDb,
            ]);

            $trip->refreshCounters();

            return [
                'trip_id' => $trip->id,
                'hold_token' => $holdToken,
                'seat_numbers' => $seatNumbers,
                'fare_per_seat' => (float) $trip->fare_per_seat,
                'total_fare' => round((float) $trip->fare_per_seat * count($seatNumbers), 2),
                'hold_minutes' => $holdMinutes,
                'expires_at' => $expiresIst->toIso8601String(),
            ];
        });
    }

    /**
     * Release previously held seats by hold token or explicit seat list.
     */
    public function releaseSeats(int $tripId, ?string $holdToken = null, ?array $seatNumbers = null): int
    {
        return DB::transaction(function () use ($tripId, $holdToken, $seatNumbers) {
            $query = DailyRideTripSeat::where('trip_id', $tripId)->where('status', 'held');

            if ($holdToken) {
                $query->where('hold_token', $holdToken);
            }
            if (!empty($seatNumbers)) {
                $clean = array_map(fn($s) => strtoupper(trim((string) $s)), $seatNumbers);
                $query->whereIn('seat_number', $clean);
            }

            if (!$holdToken && empty($seatNumbers)) {
                return 0;
            }

            $seats = $query->lockForUpdate()->get();
            if ($seats->isEmpty()) {
                return 0;
            }

            DailyRideTripSeat::whereIn('id', $seats->pluck('id'))->update([
                'status' => 'available',
                'hold_token' => null,
                'hold_expires_at' => null,
            ]);

            $trip = DailyRideTrip::find($tripId);
            if ($trip) {
                $trip->refreshCounters();
            }

            return $seats->count();
        });
    }

    /**
     * Confirm or create a seat booking inside an atomic DB transaction.
     * Works identically for Admin counter/phone bookings and Customer website/API checkout.
     */
    public function createBooking(array $data): DailyRideBooking
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $tripId = (int) $data['trip_id'];
        $source = $data['booking_source'] ?? 'admin';
        $isAdminSource = in_array($source, ['admin', 'phone', 'counter'], true);
        $holdToken = $data['hold_token'] ?? null;

        $passengersInput = $data['passengers'] ?? [];
        $seatNumbers = array_values(array_unique(array_map(
            fn($s) => strtoupper(trim((string) $s)),
            $data['seat_numbers'] ?? array_column($passengersInput, 'seat_number')
        )));

        if (empty($seatNumbers)) {
            throw new RuntimeException('Please select at least one seat.');
        }

        // Release any expired holds on this trip before acquiring row locks
        $this->tripGenerationService->releaseExpiredHolds($tripId);

        return DB::transaction(function () use ($data, $tripId, $source, $isAdminSource, $holdToken, $passengersInput, $seatNumbers, $tz) {
            $trip = DailyRideTrip::with('route.stops')->lockForUpdate()->findOrFail($tripId);
            $this->assertTripBookable($trip, !$isAdminSource, $tz);

            $seats = DailyRideTripSeat::where('trip_id', $trip->id)
                ->whereIn('seat_number', $seatNumbers)
                ->lockForUpdate()
                ->get();

            if ($seats->count() !== count($seatNumbers)) {
                throw new RuntimeException('One or more selected seats were not found on this trip.');
            }

            $nowDb = Carbon::now($tz)->setTimezone(config('app.timezone', 'UTC'));
            foreach ($seats as $seat) {
                if ($seat->status === 'available') {
                    continue;
                }
                if (
                    $seat->status === 'held'
                    && $holdToken
                    && $seat->hold_token === $holdToken
                    && (!$seat->hold_expires_at || $seat->hold_expires_at->gt($nowDb))
                ) {
                    continue;
                }
                throw new RuntimeException("Seat {$seat->seat_number} is no longer available (status: {$seat->status}).");
            }

            // Reuse existing customer by mobile or register via existing Customer model
            $customer = $this->resolveOrCreateCustomer(
                $data['customer_id'] ?? null,
                $data['customer_name'],
                $data['customer_mobile'],
                $data['customer_email'] ?? null
            );

            $pickupStop = !empty($data['pickup_stop_id']) ? DailyRideRouteStop::find($data['pickup_stop_id']) : null;
            $dropStop = !empty($data['drop_stop_id']) ? DailyRideRouteStop::find($data['drop_stop_id']) : null;

            $pickupPoint = $data['pickup_point'] ?? ($pickupStop?->stop_name ?: $trip->route->from_location);
            $dropPoint = $data['drop_point'] ?? ($dropStop?->stop_name ?: $trip->route->to_location);

            $farePerSeat = (float) $trip->fare_per_seat;
            $totalFare = round($farePerSeat * count($seatNumbers), 2);
            $paymentMethod = $data['payment_method'] ?? 'cash';

            // Determine initial booking & payment status
            $isPendingCheckout = !empty($data['hold_only_checkout']) || (!$isAdminSource && $paymentMethod === 'online' && empty($data['mark_paid']));
            $paidAmount = 0.0;
            $paymentStatus = 'pending';
            $bookingStatus = $isPendingCheckout ? 'pending' : 'confirmed';

            if (!$isPendingCheckout && !empty($data['mark_paid'])) {
                $paidAmount = min($totalFare, max(0, (float) ($data['paid_amount'] ?? $totalFare)));
                $paymentStatus = $paidAmount >= $totalFare ? 'paid' : ($paidAmount > 0 ? 'pending' : 'pending');
            } elseif ($isAdminSource && in_array($paymentMethod, ['cash', 'upi', 'online'], true) && ($data['payment_status'] ?? 'paid') === 'paid') {
                $paidAmount = $totalFare;
                $paymentStatus = 'paid';
            }

            $holdMinutes = max(1, (int) config('daily_rides.seat_hold_minutes', 5));
            $holdExpiresDb = $isPendingCheckout
                ? Carbon::now($tz)->addMinutes($holdMinutes)->setTimezone(config('app.timezone', 'UTC'))
                : null;

            if ($isPendingCheckout && !$holdToken) {
                $holdToken = 'HOLD-' . Str::upper(Str::random(16));
            }

            $booking = DailyRideBooking::create([
                'booking_number' => DailyRideBooking::generateBookingNumber(),
                'trip_id' => $trip->id,
                'customer_id' => $customer?->id,
                'customer_name' => $data['customer_name'],
                'customer_mobile' => $data['customer_mobile'],
                'pickup_stop_id' => $pickupStop?->id,
                'drop_stop_id' => $dropStop?->id,
                'pickup_point' => $pickupPoint,
                'drop_point' => $dropPoint,
                'seat_numbers_json' => $seatNumbers,
                'passenger_count' => count($seatNumbers),
                'fare_per_seat' => $farePerSeat,
                'total_fare' => $totalFare,
                'paid_amount' => $paidAmount,
                'refunded_amount' => 0,
                'booking_source' => $source,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'booking_status' => $bookingStatus,
                'hold_token' => $isPendingCheckout ? $holdToken : null,
                'hold_expires_at' => $holdExpiresDb,
                'payment_reference' => $data['payment_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            // Create per-seat passenger manifests and bind seats
            $passengersBySeat = collect($passengersInput)->keyBy(fn($p) => strtoupper(trim((string) ($p['seat_number'] ?? ''))));
            $fromSeq = $pickupStop?->stop_sequence ?? 1;
            $toSeq = $dropStop?->stop_sequence ?? max(1, $trip->route->stops->max('stop_sequence') ?? 1);

            foreach ($seats as $seat) {
                $p = $passengersBySeat->get($seat->seat_number, []);
                $passenger = DailyRideBookingPassenger::create([
                    'booking_id' => $booking->id,
                    'trip_id' => $trip->id,
                    'seat_number' => $seat->seat_number,
                    'passenger_name' => $p['passenger_name'] ?? $data['customer_name'],
                    'mobile' => $p['mobile'] ?? $data['customer_mobile'],
                    'age' => !empty($p['age']) ? (int) $p['age'] : null,
                    'gender' => $p['gender'] ?? null,
                    'pickup_point' => $p['pickup_point'] ?? $pickupPoint,
                    'drop_point' => $p['drop_point'] ?? $dropPoint,
                    'boarding_status' => 'pending',
                ]);

                $seat->update([
                    'status' => $isPendingCheckout ? 'held' : 'booked',
                    'hold_token' => $isPendingCheckout ? $holdToken : null,
                    'hold_expires_at' => $holdExpiresDb,
                    'booking_id' => $booking->id,
                    'passenger_id' => $passenger->id,
                    'from_stop_seq' => $fromSeq,
                    'to_stop_seq' => $toSeq,
                ]);
            }

            if ($paidAmount > 0) {
                DailyRidePayment::create([
                    'booking_id' => $booking->id,
                    'receipt_number' => DailyRidePayment::generateReceiptNumber(),
                    'amount' => $paidAmount,
                    'payment_method' => strtoupper($paymentMethod),
                    'transaction_id' => $data['transaction_id'] ?? $data['payment_reference'] ?? null,
                    'payment_status' => $paymentStatus,
                    'is_refund' => false,
                    'notes' => 'Booking payment recorded.',
                    'recorded_by' => auth()->user()->name ?? ucfirst($source),
                ]);
            }

            $trip->refreshCounters();

            DailyRideAuditLog::record(
                'booking',
                $booking->id,
                'booking_created',
                "Booking {$booking->booking_number} ({$booking->booking_status}) for seats " . implode(', ', $seatNumbers) . " on trip {$trip->trip_code}.",
                ['trip_id' => $trip->id, 'seats' => $seatNumbers, 'source' => $source]
            );

            return $booking->load(['trip.route', 'trip.physicalVehicle', 'trip.driver', 'passengers', 'payments']);
        });
    }

    /**
     * Idempotent payment confirmation (safe against duplicate webhooks and delayed callbacks).
     */
    public function confirmPayment(int $bookingId, array $paymentData): array
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $txRef = $paymentData['payment_reference'] ?? $paymentData['transaction_id'] ?? null;

        if ($txRef) {
            $alreadyPaid = DailyRideBooking::where('id', $bookingId)
                ->where('payment_reference', $txRef)
                ->where('payment_status', 'paid')
                ->where('booking_status', 'confirmed')
                ->first();
            if ($alreadyPaid) {
                return [
                    'status' => 'already_confirmed',
                    'booking' => $alreadyPaid->load(['trip.route', 'passengers', 'payments']),
                ];
            }
        }

        // Release expired holds first so accurate seat availability is visible
        $bookingPre = DailyRideBooking::findOrFail($bookingId);
        $this->tripGenerationService->releaseExpiredHolds($bookingPre->trip_id);

        return DB::transaction(function () use ($bookingId, $paymentData, $txRef, $tz) {
            $booking = DailyRideBooking::lockForUpdate()->findOrFail($bookingId);

            if ($booking->payment_status === 'paid' && $booking->booking_status === 'confirmed') {
                return [
                    'status' => 'already_confirmed',
                    'booking' => $booking->load(['trip.route', 'passengers', 'payments']),
                ];
            }

            // If failed callback arrived
            if (($paymentData['status'] ?? 'paid') === 'failed') {
                $booking->update([
                    'payment_status' => 'failed',
                    'booking_status' => $booking->booking_status === 'pending' ? 'expired' : $booking->booking_status,
                ]);
                DailyRideTripSeat::where('booking_id', $booking->id)
                    ->where('status', 'held')
                    ->update([
                        'status' => 'available',
                        'hold_token' => null,
                        'hold_expires_at' => null,
                        'booking_id' => null,
                        'passenger_id' => null,
                    ]);
                $booking->trip?->refreshCounters();

                return ['status' => 'failed', 'booking' => $booking->fresh()];
            }

            $trip = DailyRideTrip::lockForUpdate()->findOrFail($booking->trip_id);
            $seatNumbers = $booking->seat_numbers_json ?? [];
            $seats = DailyRideTripSeat::where('trip_id', $trip->id)
                ->whereIn('seat_number', $seatNumbers)
                ->lockForUpdate()
                ->get();

            // Delayed callback safety: NEVER confirm if any seat was already booked/held by someone else!
            $conflictedSeats = [];
            foreach ($seats as $seat) {
                $ownedByThisBooking = ($seat->booking_id === $booking->id)
                    || ($booking->hold_token && $seat->hold_token === $booking->hold_token);

                if ($seat->status === 'available' || ($seat->status === 'held' && $ownedByThisBooking)) {
                    continue;
                }
                $conflictedSeats[] = $seat->seat_number;
            }

            if (!empty($conflictedSeats)) {
                DailyRidePayment::create([
                    'booking_id' => $booking->id,
                    'receipt_number' => DailyRidePayment::generateReceiptNumber(),
                    'amount' => (float) ($paymentData['amount'] ?? $booking->total_fare),
                    'payment_method' => strtoupper((string) ($paymentData['payment_method'] ?? $booking->payment_method)),
                    'transaction_id' => $txRef,
                    'payment_status' => 'failed',
                    'is_refund' => false,
                    'notes' => 'Delayed payment conflict: seat(s) ' . implode(', ', $conflictedSeats) . ' already reassigned. Refund required.',
                    'recorded_by' => 'Payment Gateway',
                ]);

                DailyRideAuditLog::record(
                    'booking',
                    $booking->id,
                    'delayed_payment_conflict',
                    "Delayed payment rejected for {$booking->booking_number}: seat(s) " . implode(', ', $conflictedSeats) . " already reassigned.",
                    ['transaction_id' => $txRef, 'conflicted_seats' => $conflictedSeats]
                );

                throw new RuntimeException('Delayed payment conflict: seat(s) ' . implode(', ', $conflictedSeats) . ' have already been reassigned. Please initiate a refund.');
            }

            $amount = min((float) $booking->total_fare, (float) ($paymentData['amount'] ?? $booking->total_fare));
            $newPaid = round((float) $booking->paid_amount + $amount, 2);
            $isFullyPaid = $newPaid >= (float) $booking->total_fare;

            $booking->update([
                'paid_amount' => $newPaid,
                'payment_status' => $isFullyPaid ? 'paid' : 'pending',
                'booking_status' => 'confirmed',
                'payment_reference' => $txRef ?: $booking->payment_reference,
                'hold_token' => null,
                'hold_expires_at' => null,
            ]);

            foreach ($seats as $seat) {
                $passenger = $booking->passengers->firstWhere('seat_number', $seat->seat_number);
                $seat->update([
                    'status' => 'booked',
                    'hold_token' => null,
                    'hold_expires_at' => null,
                    'booking_id' => $booking->id,
                    'passenger_id' => $passenger?->id,
                ]);
            }

            DailyRidePayment::create([
                'booking_id' => $booking->id,
                'receipt_number' => DailyRidePayment::generateReceiptNumber(),
                'amount' => $amount,
                'payment_method' => strtoupper((string) ($paymentData['payment_method'] ?? $booking->payment_method)),
                'transaction_id' => $txRef,
                'payment_status' => $isFullyPaid ? 'paid' : 'pending',
                'is_refund' => false,
                'notes' => $paymentData['notes'] ?? 'Payment confirmed.',
                'recorded_by' => auth()->user()->name ?? 'System',
            ]);

            $trip->refreshCounters();

            DailyRideAuditLog::record(
                'booking',
                $booking->id,
                'payment_confirmed',
                "Payment of ₹{$amount} confirmed for {$booking->booking_number}."
            );

            return [
                'status' => 'confirmed',
                'booking' => $booking->fresh(['trip.route', 'passengers', 'payments']),
            ];
        });
    }

    /**
     * Cancel a booking, release its seats, and optionally record a refund.
     */
    public function cancelBooking(int $bookingId, ?string $reason = null, ?float $refundAmount = null, ?string $refundMethod = null): DailyRideBooking
    {
        return DB::transaction(function () use ($bookingId, $reason, $refundAmount, $refundMethod) {
            $booking = DailyRideBooking::lockForUpdate()->findOrFail($bookingId);
            if ($booking->booking_status === 'cancelled') {
                return $booking;
            }

            DailyRideTripSeat::where('booking_id', $booking->id)
                ->update([
                    'status' => 'available',
                    'hold_token' => null,
                    'hold_expires_at' => null,
                    'booking_id' => null,
                    'passenger_id' => null,
                    'from_stop_seq' => null,
                    'to_stop_seq' => null,
                ]);

            $newPaymentStatus = $booking->payment_status;
            $newRefunded = (float) $booking->refunded_amount;

            if ($refundAmount !== null && $refundAmount > 0 && (float) $booking->paid_amount > 0) {
                $allowedRefund = min($refundAmount, max(0, (float) $booking->paid_amount - $newRefunded));
                if ($allowedRefund > 0) {
                    $newRefunded = round($newRefunded + $allowedRefund, 2);
                    $newPaymentStatus = $newRefunded >= (float) $booking->paid_amount ? 'refunded' : 'partially_refunded';

                    DailyRidePayment::create([
                        'booking_id' => $booking->id,
                        'receipt_number' => DailyRidePayment::generateReceiptNumber(),
                        'amount' => $allowedRefund,
                        'payment_method' => strtoupper($refundMethod ?: $booking->payment_method),
                        'payment_status' => $newPaymentStatus,
                        'is_refund' => true,
                        'notes' => $reason ?: 'Refund on booking cancellation.',
                        'recorded_by' => auth()->user()->name ?? 'Admin',
                    ]);
                }
            }

            $booking->update([
                'booking_status' => 'cancelled',
                'payment_status' => $newPaymentStatus,
                'refunded_amount' => $newRefunded,
                'hold_token' => null,
                'hold_expires_at' => null,
                'notes' => trim(($booking->notes ? $booking->notes . "\n" : '') . ($reason ? "Cancelled: {$reason}" : 'Cancelled')),
            ]);

            $booking->trip?->refreshCounters();

            DailyRideAuditLog::record(
                'booking',
                $booking->id,
                'booking_cancelled',
                "Booking {$booking->booking_number} cancelled. " . ($reason ?? '')
            );

            return $booking->fresh(['trip.route', 'passengers', 'payments']);
        });
    }

    /**
     * Reassign seats for an existing booking atomically.
     */
    public function changeSeats(int $bookingId, array $newSeatNumbers): DailyRideBooking
    {
        $newSeatNumbers = array_values(array_unique(array_map(fn($s) => strtoupper(trim((string) $s)), $newSeatNumbers)));
        $this->tripGenerationService->releaseExpiredHolds();

        return DB::transaction(function () use ($bookingId, $newSeatNumbers) {
            $booking = DailyRideBooking::with('passengers')->lockForUpdate()->findOrFail($bookingId);
            if (in_array($booking->booking_status, ['cancelled', 'expired'], true)) {
                throw new RuntimeException('Cannot change seats for a cancelled or expired booking.');
            }
            if (count($newSeatNumbers) !== (int) $booking->passenger_count) {
                throw new RuntimeException("Please select exactly {$booking->passenger_count} seat(s) to match passenger count.");
            }

            $trip = DailyRideTrip::lockForUpdate()->findOrFail($booking->trip_id);
            $targetSeats = DailyRideTripSeat::where('trip_id', $trip->id)
                ->whereIn('seat_number', $newSeatNumbers)
                ->lockForUpdate()
                ->get();

            if ($targetSeats->count() !== count($newSeatNumbers)) {
                throw new RuntimeException('One or more target seats do not exist.');
            }

            foreach ($targetSeats as $s) {
                if ($s->status !== 'available' && $s->booking_id !== $booking->id) {
                    throw new RuntimeException("Seat {$s->seat_number} is not available.");
                }
            }

            // Free old seats owned by this booking
            DailyRideTripSeat::where('booking_id', $booking->id)->update([
                'status' => 'available',
                'booking_id' => null,
                'passenger_id' => null,
            ]);

            $passengers = $booking->passengers->values();
            foreach ($targetSeats->values() as $idx => $seat) {
                $passenger = $passengers->get($idx);
                if ($passenger) {
                    $passenger->update(['seat_number' => $seat->seat_number]);
                }
                $seat->update([
                    'status' => $booking->booking_status === 'pending' ? 'held' : 'booked',
                    'booking_id' => $booking->id,
                    'passenger_id' => $passenger?->id,
                ]);
            }

            $booking->update(['seat_numbers_json' => $newSeatNumbers]);
            $trip->refreshCounters();

            DailyRideAuditLog::record(
                'booking',
                $booking->id,
                'seats_changed',
                "Booking {$booking->booking_number} seats changed to " . implode(', ', $newSeatNumbers)
            );

            return $booking->fresh(['trip.route', 'passengers', 'payments']);
        });
    }

    /**
     * Record a manual payment against an existing booking.
     */
    public function recordPayment(int $bookingId, array $data): DailyRideBooking
    {
        return DB::transaction(function () use ($bookingId, $data) {
            $booking = DailyRideBooking::lockForUpdate()->findOrFail($bookingId);
            $amount = round((float) $data['amount'], 2);
            if ($amount <= 0) {
                throw new RuntimeException('Payment amount must be greater than 0.');
            }

            $newPaid = round((float) $booking->paid_amount + $amount, 2);
            $status = $newPaid >= (float) $booking->total_fare ? 'paid' : 'pending';

            $booking->update([
                'paid_amount' => $newPaid,
                'payment_method' => $data['payment_method'] ?? $booking->payment_method,
                'payment_status' => $status,
                'booking_status' => $booking->booking_status === 'pending' ? 'confirmed' : $booking->booking_status,
            ]);

            DailyRideTripSeat::where('booking_id', $booking->id)
                ->where('status', 'held')
                ->update(['status' => 'booked', 'hold_token' => null, 'hold_expires_at' => null]);

            DailyRidePayment::create([
                'booking_id' => $booking->id,
                'receipt_number' => DailyRidePayment::generateReceiptNumber(),
                'amount' => $amount,
                'payment_method' => strtoupper((string) ($data['payment_method'] ?? $booking->payment_method)),
                'transaction_id' => $data['transaction_id'] ?? null,
                'payment_status' => $status,
                'is_refund' => false,
                'notes' => $data['notes'] ?? 'Payment collected by Admin.',
                'recorded_by' => auth()->user()->name ?? 'Admin',
            ]);

            $booking->trip?->refreshCounters();

            DailyRideAuditLog::record(
                'booking',
                $booking->id,
                'payment_recorded',
                "Recorded ₹{$amount} payment for {$booking->booking_number}."
            );

            return $booking->fresh(['trip.route', 'passengers', 'payments']);
        });
    }

    /**
     * Process full or partial refund independently from booking status.
     */
    public function processRefund(int $bookingId, array $data): DailyRideBooking
    {
        return DB::transaction(function () use ($bookingId, $data) {
            $booking = DailyRideBooking::lockForUpdate()->findOrFail($bookingId);
            $amount = round((float) $data['amount'], 2);
            $refundable = max(0, round((float) $booking->paid_amount - (float) $booking->refunded_amount, 2));

            if ($amount <= 0 || $amount > $refundable) {
                throw new RuntimeException("Invalid refund amount. Maximum refundable is ₹{$refundable}.");
            }

            $newRefunded = round((float) $booking->refunded_amount + $amount, 2);
            $paymentStatus = $newRefunded >= (float) $booking->paid_amount ? 'refunded' : 'partially_refunded';

            $booking->update([
                'refunded_amount' => $newRefunded,
                'payment_status' => $paymentStatus,
            ]);

            DailyRidePayment::create([
                'booking_id' => $booking->id,
                'receipt_number' => DailyRidePayment::generateReceiptNumber(),
                'amount' => $amount,
                'payment_method' => strtoupper((string) ($data['payment_method'] ?? $booking->payment_method)),
                'transaction_id' => $data['transaction_id'] ?? null,
                'payment_status' => $paymentStatus,
                'is_refund' => true,
                'notes' => $data['notes'] ?? 'Refund processed.',
                'recorded_by' => auth()->user()->name ?? 'Admin',
            ]);

            $booking->trip?->refreshCounters();

            DailyRideAuditLog::record(
                'booking',
                $booking->id,
                'refund_processed',
                "Processed ₹{$amount} refund ({$paymentStatus}) for {$booking->booking_number}."
            );

            return $booking->fresh(['trip.route', 'passengers', 'payments']);
        });
    }

    private function assertTripBookable(DailyRideTrip $trip, bool $enforceOnlineRules, string $tz): void
    {
        if (!in_array($trip->trip_status, ['scheduled', 'ready_for_departure'], true)) {
            throw new RuntimeException("Trip {$trip->trip_code} is {$trip->trip_status} and cannot accept bookings.");
        }

        if ($enforceOnlineRules) {
            if (!$trip->online_booking_enabled) {
                throw new RuntimeException('Online booking is disabled for this trip.');
            }

            $departureIst = Carbon::parse($trip->journey_date->format('Y-m-d') . ' ' . $trip->departure_time, $tz);
            $cutoffAt = $departureIst->copy()->subMinutes((int) $trip->booking_cutoff_minutes);
            if (Carbon::now($tz)->gt($cutoffAt)) {
                throw new RuntimeException('Booking cutoff window has closed for this trip.');
            }
        }
    }

    private function resolveOrCreateCustomer(?int $customerId, string $name, string $mobile, ?string $email): ?Customer
    {
        if ($customerId) {
            $cust = Customer::find($customerId);
            if ($cust) {
                return $cust;
            }
        }

        $cleanMobile = preg_replace('/\s+/', '', $mobile);
        $customer = Customer::where('mobile', $cleanMobile)->first();
        if ($customer) {
            return $customer;
        }

        return Customer::create([
            'name' => $name,
            'country_code' => '+91',
            'mobile' => $cleanMobile,
            'email' => $email,
            'password' => Hash::make($cleanMobile),
            'status' => true,
        ]);
    }
}
