<?php

namespace Tests\Feature;

use App\Models\CabOrder;
use App\Models\Car;
use App\Models\CarType;
use App\Models\DailyRideBooking;
use App\Models\DailyRideDriver;
use App\Models\DailyRideRoute;
use App\Models\DailyRideSchedule;
use App\Models\DailyRideTrip;
use App\Models\DailyRideTripSeat;
use App\Models\PhysicalVehicle;
use App\Models\Roles;
use App\Models\User;
use App\Services\DailyRides\ScheduleConflictService;
use App\Services\DailyRides\ScheduleExceptionService;
use App\Services\DailyRides\SeatBookingService;
use App\Services\DailyRides\SeatLayoutService;
use App\Services\DailyRides\TripGenerationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DailyRideModuleTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        $this->admin = User::whereHas('roles', fn($q) => $q->whereRaw('LOWER(title) = ?', ['admin']))->first()
            ?? User::first();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function adminSession(): array
    {
        $perms = DB::table('permissions')->pluck('title')->toArray();
        return [
            'logged_in' => true,
            'logged_id' => $this->admin->id,
            'logged_name' => $this->admin->name,
            'permission_titles' => $perms,
        ];
    }

    public function test_complete_daily_ride_lifecycle_and_concurrency_guards(): void
    {
        $this->actingAs($this->admin);
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $today = Carbon::now($tz)->format('Y-m-d');
        $tomorrow = Carbon::now($tz)->addDay()->format('Y-m-d');

        // 1. Reuse existing Car Fleet (Bolero Plus / or first active car)
        $car = Car::where('car_name', 'like', '%BOLERO%')->first() ?? Car::first();
        $this->assertNotNull($car, 'Existing car record must exist in car table.');

        // 2. Configure seat layout & register two physical vehicles
        $layoutService = app(SeatLayoutService::class);
        $defaultLayout = $layoutService->getOrCreateDefaultForCar($car);
        $this->assertGreaterThan(0, $defaultLayout->passenger_capacity);

        // Driver seat is never bookable
        $driverCells = collect($defaultLayout->layout_json)->where('type', 'driver');
        $this->assertCount(1, $driverCells);

        $driver = DailyRideDriver::create([
            'name' => 'Ramesh Driver',
            'mobile' => '9998887771',
            'status' => 'active',
        ]);

        $vehicle1 = PhysicalVehicle::create([
            'car_id' => $car->id,
            'registration_number' => 'MP-18-TEST-01',
            'driver_id' => $driver->id,
            'seat_layout_id' => $defaultLayout->id,
            'registered_seating_capacity' => $defaultLayout->registered_capacity,
            'bookable_passenger_capacity' => $defaultLayout->passenger_capacity,
            'driver_seat_count' => 1,
            'daily_rides_enabled' => true,
            'status' => 'active',
        ]);

        $vehicle2 = PhysicalVehicle::create([
            'car_id' => $car->id,
            'registration_number' => 'MP-18-TEST-02',
            'driver_id' => null,
            'seat_layout_id' => $defaultLayout->id,
            'registered_seating_capacity' => $defaultLayout->registered_capacity,
            'bookable_passenger_capacity' => $defaultLayout->passenger_capacity,
            'driver_seat_count' => 1,
            'daily_rides_enabled' => true,
            'status' => 'active',
        ]);

        // 3. Create Route + Reverse Route via Controller (with Google Maps lat/lng)
        $resRoute = $this->withSession($this->adminSession())
            ->postJson(route('dailyRides.routes.store'), [
                'route_name' => 'Kotma to Anuppur Station',
                'from_location' => 'Kotma',
                'from_lat' => 23.2045123,
                'from_lng' => 81.9665432,
                'to_location' => 'Anuppur Railway Station',
                'to_lat' => 23.1055678,
                'to_lng' => 81.6895123,
                'distance_km' => 42,
                'estimated_duration_minutes' => 90,
                'default_fare' => 120,
                'stops' => [
                    ['stop_name' => 'Jamuna Colliery', 'stop_sequence' => 1, 'pickup_allowed' => true, 'drop_allowed' => true, 'arrival_offset_minutes' => 25, 'lat' => 23.175, 'lng' => 81.89],
                    ['stop_name' => 'Bhalumada', 'stop_sequence' => 2, 'pickup_allowed' => true, 'drop_allowed' => true, 'arrival_offset_minutes' => 50, 'lat' => 23.145, 'lng' => 81.79],
                ],
            ]);
        $resRoute->assertOk()->assertJsonPath('success', true);
        $routeId = $resRoute->json('route.id');
        $this->assertEquals(23.2045123, (float) $resRoute->json('route.from_lat'));
        $this->assertEquals(81.6895123, (float) $resRoute->json('route.to_lng'));

        $resRev = $this->withSession($this->adminSession())
            ->postJson(route('dailyRides.routes.reverse', $routeId));
        $resRev->assertOk()->assertJsonPath('success', true);
        $revRouteId = $resRev->json('route.id');
        $this->assertNotEquals($routeId, $revRouteId);
        $this->assertEquals(23.1055678, (float) $resRev->json('route.from_lat'));
        $this->assertEquals(23.2045123, (float) $resRev->json('route.to_lat'));

        // 4. Create Recurring Schedule + Return Trip & Generate 30-day Trips
        $resSched = $this->withSession($this->adminSession())
            ->postJson(route('dailyRides.schedules.store'), [
                'schedule_name' => 'Morning Express',
                'route_id' => $routeId,
                'car_id' => $car->id,
                'physical_vehicle_id' => $vehicle1->id,
                'driver_id' => $driver->id,
                'departure_time' => '06:00',
                'arrival_time' => '07:30',
                'fare_per_seat' => 120,
                'booking_cutoff_minutes' => 15,
                'frequency' => 'daily',
                'start_date' => $today,
                'no_end_date' => 1,
                'online_booking_enabled' => 1,
                'status' => 'active',
                'add_return_trip' => 1,
                'return_route_id' => $revRouteId,
                'return_departure_time' => '09:00',
                'return_arrival_time' => '10:30',
                'return_fare_per_seat' => 120,
            ]);
        $resSched->assertOk()->assertJsonPath('success', true);
        $primarySchedId = $resSched->json('data.schedule.id');
        $this->assertGreaterThanOrEqual(60, $resSched->json('data.trips_created'));

        // Verify creating schedule via static text Vehicle Number + Driver Name inputs
        $resStaticSched = $this->withSession($this->adminSession())
            ->postJson(route('dailyRides.schedules.store'), [
                'schedule_name' => 'Afternoon Static Input Test',
                'route_id' => $routeId,
                'car_id' => $car->id,
                'vehicle_registration_number' => 'MP-18-AUTO-99',
                'driver_name' => 'Suresh Verma',
                'passenger_capacity' => 8,
                'departure_time' => '15:00',
                'arrival_time' => '16:30',
                'fare_per_seat' => 110,
                'frequency' => 'one_time',
                'start_date' => $today,
            ]);
        $resStaticSched->assertOk()->assertJsonPath('success', true);
        $this->assertSame('MP-18-AUTO-99', $resStaticSched->json('data.schedule.physical_vehicle.registration_number'));
        $this->assertSame('Suresh Verma', $resStaticSched->json('data.schedule.driver.name'));

        // 5. Idempotency: Running generator again must create 0 duplicates
        $genService = app(TripGenerationService::class);
        $secondRun = $genService->generateAllActiveSchedules();
        $this->assertSame(0, $secondRun['created']);

        // 6. Conflict check: overlapping schedule for same vehicle must fail validation
        $conflictService = app(ScheduleConflictService::class);
        $overlapThrown = false;
        try {
            $conflictService->validateSchedulePayload([
                'route_id' => $routeId,
                'car_id' => $car->id,
                'physical_vehicle_id' => $vehicle1->id,
                'driver_id' => $driver->id,
                'departure_time' => '06:30',
                'arrival_time' => '08:00',
                'frequency' => 'daily',
                'start_date' => $today,
                'no_end_date' => true,
            ]);
        } catch (ValidationException $e) {
            $overlapThrown = true;
        }
        $this->assertTrue($overlapThrown, 'Overlapping vehicle schedule must be rejected.');

        // 7. Conflict check against full-cab CabOrder when physical vehicle is assigned
        CabOrder::create([
            'order_number' => 'SBD-TEST-' . uniqid(),
            'booking_status' => 'confirmed',
            'customer_name' => 'Full Cab Guest',
            'customer_mobile' => '9000000001',
            'car_id' => $car->id,
            'physical_vehicle_id' => $vehicle2->id,
            'car_name' => $car->car_name,
            'trip_type' => 'one_way',
            'pickup_address' => 'Kotma',
            'drop_address' => 'Shahdol',
            'pickup_date' => $tomorrow,
            'pickup_time' => '10:00 AM to 12:00 PM',
        ]);

        $cabConflictThrown = false;
        try {
            $conflictService->validateSchedulePayload([
                'route_id' => $routeId,
                'car_id' => $car->id,
                'physical_vehicle_id' => $vehicle2->id,
                'departure_time' => '10:30',
                'arrival_time' => '12:00',
                'frequency' => 'daily',
                'start_date' => $today,
                'no_end_date' => true,
            ]);
        } catch (ValidationException $e) {
            $cabConflictThrown = true;
        }
        $this->assertTrue($cabConflictThrown, 'Conflict with existing full-cab order must be rejected.');

        // 8. Independent seat inventory across dates & Multi-seat booking
        $tripDay1 = DailyRideTrip::where('schedule_id', $primarySchedId)->whereDate('journey_date', $today)->firstOrFail();
        $tripDay2 = DailyRideTrip::where('schedule_id', $primarySchedId)->whereDate('journey_date', $tomorrow)->firstOrFail();

        $availSeats = $tripDay1->seats()->where('status', 'available')->pluck('seat_number')->take(2)->values()->all();
        $this->assertCount(2, $availSeats);

        $bookingService = app(SeatBookingService::class);
        $booking1 = $bookingService->createBooking([
            'trip_id' => $tripDay1->id,
            'customer_name' => 'Amit Verma',
            'customer_mobile' => '9876543210',
            'seat_numbers' => $availSeats,
            'passengers' => [
                ['seat_number' => $availSeats[0], 'passenger_name' => 'Amit Verma', 'mobile' => '9876543210'],
                ['seat_number' => $availSeats[1], 'passenger_name' => 'Neha Verma', 'mobile' => '9876543211'],
            ],
            'booking_source' => 'counter',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $this->assertSame('confirmed', $booking1->booking_status);
        $this->assertSame(240.0, (float) $booking1->total_fare);

        // Day 2 must remain 100% unaffected
        $tripDay2->refresh();
        $this->assertSame(0, $tripDay2->booked_seats_count);

        // 9. Prevent simultaneous double booking of already-booked seat (admin/counter)
        $doubleBookingRejected = false;
        try {
            $bookingService->createBooking([
                'trip_id' => $tripDay1->id,
                'customer_name' => 'Second User',
                'customer_mobile' => '9111111111',
                'seat_numbers' => [$availSeats[0]],
                'passengers' => [['seat_number' => $availSeats[0], 'passenger_name' => 'Second User', 'mobile' => '9111111111']],
                'booking_source' => 'counter',
                'payment_method' => 'cash',
            ]);
        } catch (\RuntimeException $e) {
            $doubleBookingRejected = true;
        }
        $this->assertTrue($doubleBookingRejected, 'Double booking same seat must fail.');

        // 10. Hold expiry + Delayed payment callback protection (on future tripDay2 before cutoff)
        $thirdSeat = $tripDay2->seats()->where('status', 'available')->value('seat_number');
        $pendingBooking = $bookingService->createBooking([
            'trip_id' => $tripDay2->id,
            'customer_name' => 'Online Hold User',
            'customer_mobile' => '9222222222',
            'seat_numbers' => [$thirdSeat],
            'passengers' => [['seat_number' => $thirdSeat, 'passenger_name' => 'Online Hold User', 'mobile' => '9222222222']],
            'booking_source' => 'website',
            'payment_method' => 'online',
            'hold_only_checkout' => true,
        ]);
        $this->assertSame('pending', $pendingBooking->booking_status);

        // Force hold expiry and release
        DailyRideTripSeat::where('booking_id', $pendingBooking->id)->update(['hold_expires_at' => now()->subMinutes(10)]);
        $released = $genService->releaseExpiredHolds($tripDay2->id);
        $this->assertSame(1, $released);
        $this->assertSame('expired', $pendingBooking->fresh()->booking_status);

        // Reassign the freed seat to another customer
        $reassignedBooking = $bookingService->createBooking([
            'trip_id' => $tripDay2->id,
            'customer_name' => 'Walkin User',
            'customer_mobile' => '9333333333',
            'seat_numbers' => [$thirdSeat],
            'passengers' => [['seat_number' => $thirdSeat, 'passenger_name' => 'Walkin User', 'mobile' => '9333333333']],
            'booking_source' => 'counter',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);
        $this->assertSame('confirmed', $reassignedBooking->booking_status);

        // Delayed payment webhook for expired $pendingBooking must NOT overwrite $reassignedBooking!
        $delayedBlocked = false;
        try {
            $bookingService->confirmPayment($pendingBooking->id, [
                'amount' => 120,
                'payment_method' => 'online',
                'transaction_id' => 'TXN-DELAYED-999',
            ]);
        } catch (\RuntimeException $e) {
            $delayedBlocked = true;
        }
        $this->assertTrue($delayedBlocked, 'Delayed payment against reassigned seat must be blocked.');

        // 11. Vehicle Replacement preserves confirmed bookings
        $exceptionService = app(ScheduleExceptionService::class);
        $modifiedTrip = $exceptionService->modifySingleTrip($tripDay1, [
            'physical_vehicle_id' => $vehicle2->id,
            'reason' => 'Breakdown replacement test',
        ]);
        $this->assertSame($vehicle2->id, $modifiedTrip->physical_vehicle_id);
        $this->assertSame(2, $modifiedTrip->booked_seats_count);

        // 12. Public API checks (no PII exposed) & Admin Dashboard Route Check
        $apiResp = $this->getJson("/api/v1/daily-rides/trips/{$tripDay2->id}/seat-availability");
        $apiResp->assertOk()->assertJsonPath('status', 1);
        $seatSample = $apiResp->json('data.seats.0');
        $this->assertArrayNotHasKey('customer_mobile', $seatSample);
        $this->assertArrayNotHasKey('passenger_name', $seatSample);

        $dashResp = $this->withSession($this->adminSession())->get(route('dailyRides.index'));
        $dashResp->assertOk()->assertSee('Daily Ride Management');

        // 13. Boarding status update, PDF/Excel exports, and Reports endpoint
        $firstPax = $booking1->passengers()->first();
        $this->withSession($this->adminSession())
            ->postJson(route('dailyRides.passengers.boarding', $firstPax->id), ['boarding_status' => 'boarded'])
            ->assertOk();
        $this->assertSame('boarded', $firstPax->fresh()->boarding_status);

        $this->withSession($this->adminSession())
            ->get(route('dailyRides.bookings.ticketPdf', $booking1->id))
            ->assertOk();

        $this->withSession($this->adminSession())
            ->get(route('dailyRides.passengers.pdf', $tripDay1->id))
            ->assertOk();

        $repResp = $this->withSession($this->adminSession())->getJson(route('dailyRides.reports'));
        $repResp->assertOk()->assertJsonPath('success', true);

        // 14. Car Fleet physical vehicles & seat layout endpoints
        $this->withSession($this->adminSession())
            ->getJson(route('car.vehicles.index', ['car_id' => $car->id]))
            ->assertOk()
            ->assertJsonPath('success', true);

        // 15. Verify customer website APIs (routes slug/meta, trip detail, cancellation preview, ticket, my-bookings)
        $custRoutes = $this->getJson('/api/v1/daily-rides/routes');
        $custRoutes->assertOk()->assertJsonPath('status', 1);
        $this->assertNotEmpty($custRoutes->json('data.0.slug'));
        $this->assertNotEmpty($custRoutes->json('meta.payment_methods'));

        $this->getJson("/api/v1/daily-rides/trips/{$tripDay2->id}")
            ->assertOk()
            ->assertJsonPath('status', 1)
            ->assertJsonPath('meta.seat_hold_minutes', 5);

        $this->getJson("/api/v1/daily-rides/bookings/{$reassignedBooking->booking_number}/cancellation-preview?mobile=9333333333")
            ->assertOk()
            ->assertJsonPath('status', 1)
            ->assertJsonPath('data.eligible', true);

        $this->get("/api/v1/daily-rides/bookings/{$reassignedBooking->booking_number}/ticket?mobile=9333333333")
            ->assertOk();

        // 16. Verify existing full-cab API remains operational
        $this->getJson('/api/v1/cars')->assertOk();
    }
}
