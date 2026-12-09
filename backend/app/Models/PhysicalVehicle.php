<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PhysicalVehicle extends Model
{
    protected $table = 'physical_vehicles';

    protected $fillable = [
        'car_id',
        'registration_number',
        'driver_id',
        'seat_layout_id',
        'registered_seating_capacity',
        'bookable_passenger_capacity',
        'driver_seat_count',
        'daily_rides_enabled',
        'status',
        'notes',
    ];

    protected $casts = [
        'daily_rides_enabled' => 'boolean',
        'registered_seating_capacity' => 'integer',
        'bookable_passenger_capacity' => 'integer',
        'driver_seat_count' => 'integer',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(DailyRideDriver::class, 'driver_id');
    }

    public function seatLayout(): BelongsTo
    {
        return $this->belongsTo(VehicleSeatLayout::class, 'seat_layout_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DailyRideSchedule::class, 'physical_vehicle_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(DailyRideTrip::class, 'physical_vehicle_id');
    }
}
