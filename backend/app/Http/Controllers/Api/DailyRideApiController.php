<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyRideBooking;
use App\Models\DailyRideRoute;
use App\Models\DailyRideTrip;
use App\Models\VehicleSeatLayout;
use App\Services\DailyRides\SeatBookingService;
use App\Services\DailyRides\TripGenerationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DailyRideApiController extends Controller
{
    public function __construct(
        protected TripGenerationService $tripGenerationService,
        protected SeatBookingService $seatBookingService
    ) {
    }

    private function formatTripForPublic(DailyRideTrip $trip): DailyRideTrip
    {
        if ($trip->relationLoaded('car') && $trip->car) {
            $photo = $trip->car->car_photos;
            if ($photo && !str_starts_with((string) $photo, 'http')) {
                $trip->car->car_photos = asset('images/car/' . ltrim((string) $photo, '/'));
            }
        }
        return $trip;
    }

    private function buildEnabledPaymentMethods(): array
    {
        $cfg = config('daily_rides.payment_methods', []);
        $methods = [];

        if (!empty($cfg['online_gateway']) && !empty(env('RAZORPAY_KEY_ID'))) {
            $methods[] = [
                'id' => 'online',
                'label' => 'Pay Online (UPI / Cards / Net Banking)',
                'badge' => 'Instant Online Payment',
                'description' => 'Pay securely via UPI, Debit Card, Credit Card, or Net Banking.',
            ];
        }
        if (!empty($cfg['pay_at_boarding'])) {
            $methods[] = [
                'id' => 'pay_at_boarding',
                'label' => 'Pay at Boarding (Cash / UPI)',
                'badge' => 'Zero Advance Required',
                'description' => 'Reserve your seat now and pay directly when boarding the vehicle.',
            ];
        }
        if (!empty($cfg['pay_at_counter'])) {
            $methods[] = [
                'id' => 'cash',
                'label' => 'Pay at Office Counter',
                'badge' => 'Booking Office',
                'description' => 'Confirm seat reservation and pay at SBD Tour & Travels office counter.',
            ];
        }

        return $methods;
    }

    private function computeCancellationPreview(DailyRideBooking $booking): array
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $policy = config('daily_rides.cancellation_policy', []);
        $freeHours = (int) ($policy['free_cancel_hours'] ?? 2);
        $partialPct = (float) ($policy['partial_fee_percent'] ?? 20);
        $noRefundMins = (int) ($policy['no_refund_minutes'] ?? 30);

        if ($booking->booking_status === 'cancelled') {
            return [
                'eligible' => false,
                'reason' => 'This booking is already cancelled.',
                'fee_percent' => 0,
                'fee_amount' => 0.0,
                'refund_amount' => 0.0,
                'paid_amount' => (float) $booking->paid_amount,
                'policy_summary' => [],
            ];
        }
        if ($booking->booking_status === 'completed') {
            return [
                'eligible' => false,
                'reason' => 'Completed trips cannot be cancelled.',
                'fee_percent' => 0,
                'fee_amount' => 0.0,
                'refund_amount' => 0.0,
                'paid_amount' => (float) $booking->paid_amount,
                'policy_summary' => [],
            ];
        }

        $trip = $booking->trip;
        $now = Carbon::now($tz);
        $depDt = ($trip && $trip->journey_date && $trip->departure_time)
            ? Carbon::parse($trip->journey_date->format('Y-m-d') . ' ' . $trip->departure_time, $tz)
            : $now->copy()->addHours(24);
        $minsLeft = (int) $now->diffInMinutes($depDt, false);

        if ($minsLeft < 0 || ($trip && in_array($trip->trip_status, ['in_transit', 'completed', 'cancelled'], true))) {
            return [
                'eligible' => false,
                'reason' => 'Trip has already departed or closed.',
                'fee_percent' => 100,
                'fee_amount' => (float) $booking->paid_amount,
                'refund_amount' => 0.0,
                'paid_amount' => (float) $booking->paid_amount,
                'policy_summary' => [],
            ];
        }

        $paid = max(0.0, (float) $booking->paid_amount - (float) $booking->refunded_amount);
        if ($minsLeft >= ($freeHours * 60)) {
            $feePct = 0.0;
        } elseif ($minsLeft >= $noRefundMins) {
            $feePct = $partialPct;
        } else {
            $feePct = 100.0;
        }

        $feeAmount = round($paid * ($feePct / 100), 2);
        $refundAmount = max(0.0, round($paid - $feeAmount, 2));

        return [
            'eligible' => true,
            'minutes_before_departure' => $minsLeft,
            'fee_percent' => $feePct,
            'fee_amount' => $feeAmount,
            'refund_amount' => $refundAmount,
            'paid_amount' => $paid,
            'reason' => $paid > 0
                ? ($feePct === 0.0 ? 'Free cancellation eligible (100% refundable).' : "Cancellation fee {$feePct}% applies.")
                : 'No advance payment recorded; seats will be released immediately.',
            'policy_summary' => [
                "Free cancellation up to {$freeHours} hours before departure.",
                "{$partialPct}% deduction between {$noRefundMins} minutes and {$freeHours} hours before departure.",
                "No refund within {$noRefundMins} minutes of departure. Paid refunds are settled according to payment method.",
            ],
        ];
    }

    /**
     * GET /api/v1/daily-rides/routes
     */
    public function routes()
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $today = Carbon::now($tz)->toDateString();

        $routes = DailyRideRoute::with([
            'stops' => fn($q) => $q->orderBy('stop_sequence'),
            'schedules' => fn($q) => $q->where('status', 'active')->where('online_booking_enabled', true),
        ])
            ->where('status', 'active')
            ->orderBy('route_name')
            ->get()
            ->map(function (DailyRideRoute $r) use ($today) {
                $r->setAttribute('slug', Str::slug($r->from_location . '-to-' . $r->to_location));
                $departures = $r->schedules->count();
                $minFare = $r->schedules->min('fare_per_seat') ?? $r->default_fare;
                $todayTrips = DailyRideTrip::where('route_id', $r->id)
                    ->whereDate('journey_date', $today)
                    ->whereIn('trip_status', ['scheduled', 'ready_for_departure'])
                    ->where('online_booking_enabled', true)
                    ->where('available_seats_count', '>', 0)
                    ->count();
                $r->setAttribute('daily_departures', $departures);
                $r->setAttribute('min_fare', (float) $minFare);
                $r->setAttribute('today_available_trips', $todayTrips);
                $r->makeHidden('schedules');
                return $r;
            });

        return response()->json([
            'status' => 1,
            'data' => $routes,
            'meta' => [
                'advance_booking_window_days' => (int) config('daily_rides.advance_booking_window_days', 30),
                'seat_hold_minutes' => (int) config('daily_rides.seat_hold_minutes', 5),
                'payment_methods' => $this->buildEnabledPaymentMethods(),
                'cancellation_policy' => config('daily_rides.cancellation_policy'),
            ],
        ]);
    }

    /**
     * GET /api/v1/daily-rides/dates?route_id=...
     */
    public function availableDates(Request $request)
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $today = Carbon::now($tz)->toDateString();

        $dates = DailyRideTrip::selectRaw('journey_date, COUNT(*) as trip_count, SUM(available_seats_count) as available_seats')
            ->whereDate('journey_date', '>=', $today)
            ->whereIn('trip_status', ['scheduled', 'ready_for_departure'])
            ->where('online_booking_enabled', true)
            ->where('available_seats_count', '>', 0)
            ->when($request->query('route_id'), fn($q, $r) => $q->where('route_id', $r))
            ->groupBy('journey_date')
            ->orderBy('journey_date')
            ->get();

        return response()->json(['status' => 1, 'data' => $dates]);
    }

    /**
     * GET /api/v1/daily-rides/trips
     */
    public function trips(Request $request)
    {
        $this->tripGenerationService->releaseExpiredHolds();

        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $date = $request->query('journey_date') ?: Carbon::now($tz)->toDateString();

        $trips = DailyRideTrip::with([
            'route.stops',
            'car:id,car_type_id,car_name,is_ac,car_photos,car_seats',
            'car.carType:id,car_type',
            'physicalVehicle:id,car_id,registration_number,bookable_passenger_capacity',
        ])
            ->whereDate('journey_date', $date)
            ->whereIn('trip_status', ['scheduled', 'ready_for_departure'])
            ->where('online_booking_enabled', true)
            ->when($request->query('route_id'), fn($q, $r) => $q->where('route_id', $r))
            ->when($request->query('from'), fn($q, $from) => $q->whereHas('route', fn($r) => $r->where('from_location', 'like', "%{$from}%")))
            ->when($request->query('to'), fn($q, $to) => $q->whereHas('route', fn($r) => $r->where('to_location', 'like', "%{$to}%")))
            ->orderBy('departure_time')
            ->get()
            ->map(fn(DailyRideTrip $t) => $this->formatTripForPublic($t));

        return response()->json(['status' => 1, 'data' => $trips]);
    }

    /**
     * GET /api/v1/daily-rides/trips/{id}
     * Note: Does NOT expose private passenger PII.
     */
    public function tripDetail(int $id)
    {
        $this->tripGenerationService->releaseExpiredHolds($id);

        $trip = DailyRideTrip::with([
            'route.stops',
            'car:id,car_type_id,car_name,is_ac,car_photos,car_seats,booking_includes,trip_policies',
            'car.carType:id,car_type',
            'physicalVehicle:id,car_id,registration_number,bookable_passenger_capacity',
            'seatLayout',
        ])->findOrFail($id);

        $this->formatTripForPublic($trip);

        return response()->json([
            'status' => 1,
            'data' => $trip,
            'meta' => [
                'seat_hold_minutes' => (int) config('daily_rides.seat_hold_minutes', 5),
                'payment_methods' => $this->buildEnabledPaymentMethods(),
                'cancellation_policy' => config('daily_rides.cancellation_policy'),
            ],
        ]);
    }

    /**
     * GET /api/v1/daily-rides/seat-layouts/{id}
     */
    public function seatLayout(int $id)
    {
        $layout = VehicleSeatLayout::with('car:id,car_name,car_seats')->findOrFail($id);
        return response()->json(['status' => 1, 'data' => $layout]);
    }

    /**
     * GET /api/v1/daily-rides/trips/{id}/seat-availability
     * Public-safe seat map: exposes only seat_number, grid coordinates, and status.
     */
    public function seatAvailability(int $id)
    {
        $this->tripGenerationService->releaseExpiredHolds($id);

        $trip = DailyRideTrip::with('seatLayout')->findOrFail($id);
        $seats = $trip->seats()
            ->select(['seat_number', 'row_index', 'col_index', 'seat_section', 'status'])
            ->orderBy('row_index')
            ->orderBy('col_index')
            ->get();

        return response()->json([
            'status' => 1,
            'data' => [
                'trip_id' => $trip->id,
                'trip_code' => $trip->trip_code,
                'fare_per_seat' => (float) $trip->fare_per_seat,
                'total_passenger_seats' => $trip->total_passenger_seats,
                'available_seats_count' => $trip->available_seats_count,
                'layout' => $trip->seatLayout,
                'seats' => $seats,
            ],
        ]);
    }

    /**
     * POST /api/v1/daily-rides/calculate-fare
     */
    public function calculateFare(Request $request)
    {
        $data = $request->validate([
            'trip_id' => 'required|exists:daily_ride_trips,id',
            'seat_count' => 'required|integer|min:1|max:50',
        ]);

        $trip = DailyRideTrip::findOrFail($data['trip_id']);
        $farePerSeat = (float) $trip->fare_per_seat;
        $total = round($farePerSeat * (int) $data['seat_count'], 2);

        return response()->json([
            'status' => 1,
            'data' => [
                'trip_id' => $trip->id,
                'fare_per_seat' => $farePerSeat,
                'seat_count' => (int) $data['seat_count'],
                'total_fare' => $total,
                'currency' => '₹',
            ],
        ]);
    }

    /**
     * POST /api/v1/daily-rides/holds
     */
    public function holdSeats(Request $request)
    {
        $data = $request->validate([
            'trip_id' => 'required|exists:daily_ride_trips,id',
            'seat_numbers' => 'required|array|min:1',
            'seat_numbers.*' => 'required|string',
        ]);

        try {
            $hold = $this->seatBookingService->holdSeats((int) $data['trip_id'], $data['seat_numbers'], null, true);
            return response()->json(['status' => 1, 'data' => $hold]);
        } catch (\Throwable $e) {
            return response()->json(['status' => 0, 'message' => $e->getMessage()], 409);
        }
    }

    /**
     * POST /api/v1/daily-rides/holds/release
     */
    public function releaseSeats(Request $request)
    {
        $data = $request->validate([
            'trip_id' => 'required|exists:daily_ride_trips,id',
            'hold_token' => 'required|string',
        ]);

        $count = $this->seatBookingService->releaseSeats((int) $data['trip_id'], $data['hold_token']);
        return response()->json(['status' => 1, 'released' => $count]);
    }

    /**
     * POST /api/v1/daily-rides/bookings
     */
    public function createBooking(Request $request)
    {
        $data = $request->validate([
            'trip_id' => 'required|exists:daily_ride_trips,id',
            'hold_token' => 'nullable|string',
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
            'payment_method' => 'required|in:cash,upi,online,pay_at_boarding',
            'booking_source' => 'nullable|in:website,phone,counter',
            'hold_only_checkout' => 'nullable|boolean',
        ]);

        $data['booking_source'] = $data['booking_source'] ?? 'website';
        if (auth('sanctum')->check()) {
            $data['customer_id'] = auth('sanctum')->id();
        }

        try {
            $booking = $this->seatBookingService->createBooking($data);
            return response()->json([
                'status' => 1,
                'message' => 'Seat booking created successfully.',
                'data' => $booking,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json(['status' => 0, 'message' => $e->getMessage()], 409);
        }
    }

    /**
     * POST /api/v1/daily-rides/bookings/{bookingNumber}/confirm-payment
     */
    public function confirmPayment(Request $request, string $bookingNumber)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'nullable|string|max:50',
            'transaction_id' => 'nullable|string|max:120',
            'payment_reference' => 'nullable|string|max:120',
            'status' => 'nullable|in:paid,failed',
            'notes' => 'nullable|string|max:300',
        ]);

        $booking = DailyRideBooking::where('booking_number', $bookingNumber)->firstOrFail();

        try {
            $res = $this->seatBookingService->confirmPayment($booking->id, $data);
            return response()->json([
                'status' => 1,
                'result' => $res['status'],
                'data' => $res['booking'],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 0,
                'error_code' => 'SEAT_CONFLICT_REFUND_REQUIRED',
                'message' => $e->getMessage(),
            ], 409);
        }
    }

    /**
     * POST /api/v1/daily-rides/bookings/{bookingNumber}/cancel
     */
    public function cancelBooking(Request $request, string $bookingNumber)
    {
        $booking = DailyRideBooking::with('trip')->where('booking_number', $bookingNumber)->firstOrFail();

        $cust = $request->bearerToken() ? auth('sanctum')->user() : null;
        if ($cust) {
            if ($booking->customer_id && $booking->customer_id !== $cust->id && $cust->mobile !== $booking->customer_mobile) {
                return response()->json(['status' => 0, 'message' => 'Forbidden'], 403);
            }
        } elseif ($request->input('customer_mobile') !== $booking->customer_mobile) {
            return response()->json(['status' => 0, 'message' => 'Verification mobile mismatch.'], 403);
        }

        $preview = $this->computeCancellationPreview($booking);
        if (!$preview['eligible']) {
            return response()->json(['status' => 0, 'message' => $preview['reason']], 422);
        }

        $updated = $this->seatBookingService->cancelBooking(
            $booking->id,
            $request->input('reason'),
            $preview['refund_amount'] > 0 ? $preview['refund_amount'] : null
        );
        return response()->json([
            'status' => 1,
            'message' => 'Booking cancelled.',
            'data' => $updated,
            'cancellation' => $preview,
        ]);
    }

    /**
     * GET /api/v1/daily-rides/bookings/{bookingNumber}/cancellation-preview
     */
    public function cancellationPreview(Request $request, string $bookingNumber)
    {
        $booking = DailyRideBooking::with('trip')->where('booking_number', $bookingNumber)->firstOrFail();

        $cust = $request->bearerToken() ? auth('sanctum')->user() : null;
        if ($cust) {
            if ($booking->customer_id && $booking->customer_id !== $cust->id && $cust->mobile !== $booking->customer_mobile) {
                return response()->json(['status' => 0, 'message' => 'Forbidden'], 403);
            }
        } elseif ($request->query('mobile') !== $booking->customer_mobile) {
            return response()->json(['status' => 0, 'message' => 'Provide customer mobile or bearer token.'], 403);
        }

        return response()->json([
            'status' => 1,
            'data' => $this->computeCancellationPreview($booking),
        ]);
    }

    /**
     * GET /api/v1/daily-rides/my-bookings (auth:sanctum)
     */
    public function myBookings(Request $request)
    {
        $cust = auth('sanctum')->user();
        if (!$cust) {
            return response()->json(['status' => 0, 'message' => 'Unauthenticated'], 401);
        }

        $bookings = DailyRideBooking::with([
            'trip.route',
            'trip.car:id,car_name,is_ac,car_photos',
            'trip.physicalVehicle:id,car_id,registration_number',
            'passengers',
            'payments',
        ])
            ->where(function ($q) use ($cust) {
                $q->where('customer_id', $cust->id);
                if (!empty($cust->mobile)) {
                    $q->orWhere('customer_mobile', $cust->mobile);
                }
            })
            ->orderByDesc('id')
            ->get()
            ->map(function (DailyRideBooking $b) {
                if ($b->trip) {
                    $this->formatTripForPublic($b->trip);
                }
                $b->setAttribute('cancellation_preview', $this->computeCancellationPreview($b));
                return $b;
            });

        return response()->json(['status' => 1, 'data' => $bookings]);
    }

    /**
     * GET /api/v1/daily-rides/bookings/{bookingNumber}/ticket
     */
    public function downloadTicket(Request $request, string $bookingNumber)
    {
        $booking = DailyRideBooking::with([
            'trip.route',
            'trip.physicalVehicle.car',
            'trip.driver',
            'passengers',
            'payments',
        ])->where('booking_number', $bookingNumber)->firstOrFail();

        $cust = $request->bearerToken() ? auth('sanctum')->user() : null;
        if (!$cust && $request->query('mobile') !== $booking->customer_mobile) {
            return response()->json(['status' => 0, 'message' => 'Provide customer mobile or bearer token to download ticket.'], 403);
        }
        if ($cust && $booking->customer_id && $booking->customer_id !== $cust->id && $cust->mobile !== $booking->customer_mobile) {
            return response()->json(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        $pdf = Pdf::loadView('dailyRides.pdf.ticket', compact('booking'));
        if ($request->boolean('stream')) {
            return $pdf->stream("Ticket-{$booking->booking_number}.pdf");
        }
        return $pdf->download("Ticket-{$booking->booking_number}.pdf");
    }

    /**
     * GET /api/v1/daily-rides/bookings/{bookingNumber}
     */
    public function bookingDetail(Request $request, string $bookingNumber)
    {
        $booking = DailyRideBooking::with(['trip.route', 'trip.car:id,car_name,is_ac,car_photos', 'trip.physicalVehicle:id,registration_number', 'trip.driver:id,name', 'passengers', 'payments'])
            ->where('booking_number', $bookingNumber)
            ->firstOrFail();

        $cust = $request->bearerToken() ? auth('sanctum')->user() : null;
        if (!$cust && $request->query('mobile') !== $booking->customer_mobile) {
            return response()->json(['status' => 0, 'message' => 'Provide customer mobile or bearer token to view booking details.'], 403);
        }
        if ($cust && $booking->customer_id && $booking->customer_id !== $cust->id && $cust->mobile !== $booking->customer_mobile) {
            return response()->json(['status' => 0, 'message' => 'Forbidden'], 403);
        }

        if ($booking->trip) {
            $this->formatTripForPublic($booking->trip);
        }
        $booking->setAttribute('cancellation_preview', $this->computeCancellationPreview($booking));

        return response()->json(['status' => 1, 'data' => $booking]);
    }

    /**
     * GET /api/v1/daily-rides/trips/{id}/passengers (Admin / Sanctum Auth only)
     */
    public function passengerList(Request $request, int $id)
    {
        if (!auth()->check() && !auth('sanctum')->check()) {
            return response()->json(['status' => 0, 'message' => 'Unauthenticated'], 401);
        }

        $trip = DailyRideTrip::with(['route', 'passengers.booking:id,booking_number,payment_status,booking_status'])
            ->findOrFail($id);

        return response()->json([
            'status' => 1,
            'data' => [
                'trip_code' => $trip->trip_code,
                'journey_date' => $trip->journey_date?->format('Y-m-d'),
                'passengers' => $trip->passengers,
            ],
        ]);
    }
}
