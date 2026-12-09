<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyRideTrip extends Model
{
    protected $table = 'daily_ride_trips';

    protected $fillable = [
        'trip_code',
        'schedule_id',
        'route_id',
        'car_id',
        'physical_vehicle_id',
        'driver_id',
        'seat_layout_id',
        'journey_date',
        'departure_time',
        'arrival_time',
        'fare_per_seat',
        'booking_cutoff_minutes',
        'total_passenger_seats',
        'booked_seats_count',
        'held_seats_count',
        'available_seats_count',
        'revenue_amount',
        'trip_status',
        'online_booking_enabled',
        'is_custom_modified',
        'notes',
    ];

    protected $casts = [
        'journey_date' => 'date:Y-m-d',
        'fare_per_seat' => 'float',
        'booking_cutoff_minutes' => 'integer',
        'total_passenger_seats' => 'integer',
        'booked_seats_count' => 'integer',
        'held_seats_count' => 'integer',
        'available_seats_count' => 'integer',
        'revenue_amount' => 'float',
        'online_booking_enabled' => 'boolean',
        'is_custom_modified' => 'boolean',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DailyRideSchedule::class, 'schedule_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(DailyRideRoute::class, 'route_id');
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function physicalVehicle(): BelongsTo
    {
        return $this->belongsTo(PhysicalVehicle::class, 'physical_vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(DailyRideDriver::class, 'driver_id');
    }

    public function seatLayout(): BelongsTo
    {
        return $this->belongsTo(VehicleSeatLayout::class, 'seat_layout_id');
    }

    public function seats(): HasMany
    {
        return $this->hasMany(DailyRideTripSeat::class, 'trip_id')->orderBy('row_index')->orderBy('col_index');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(DailyRideBooking::class, 'trip_id')->orderByDesc('created_at');
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(DailyRideBookingPassenger::class, 'trip_id')->orderBy('seat_number');
    }

    public function refreshCounters(): void
    {
        $booked = $this->seats()->where('status', 'booked')->count();
        $held = $this->seats()->where('status', 'held')->count();
        $available = $this->seats()->where('status', 'available')->count();
        $total = $this->seats()->where('status', '!=', 'disabled')->count();
        $revenue = (float) $this->bookings()
            ->whereNotIn('booking_status', ['cancelled', 'expired'])
            ->sum('paid_amount');

        $this->update([
            'total_passenger_seats' => $total,
            'booked_seats_count' => $booked,
            'held_seats_count' => $held,
            'available_seats_count' => $available,
            'revenue_amount' => $revenue,
        ]);
    }

    public static function generateTripCode(): string
    {
        $maxId = (int) static::max('id');
        return 'TRP-' . str_pad((string) ($maxId + 1), 4, '0', STR_PAD_LEFT);
    }
}
