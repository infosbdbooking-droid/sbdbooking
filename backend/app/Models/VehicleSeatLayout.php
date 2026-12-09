<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleSeatLayout extends Model
{
    protected $table = 'vehicle_seat_layouts';

    protected $fillable = [
        'car_id',
        'name',
        'rows',
        'cols',
        'driver_position',
        'registered_capacity',
        'passenger_capacity',
        'driver_seats',
        'layout_json',
        'is_default',
    ];

    protected $casts = [
        'layout_json' => 'array',
        'is_default' => 'boolean',
        'rows' => 'integer',
        'cols' => 'integer',
        'registered_capacity' => 'integer',
        'passenger_capacity' => 'integer',
        'driver_seats' => 'integer',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function physicalVehicles(): HasMany
    {
        return $this->hasMany(PhysicalVehicle::class, 'seat_layout_id');
    }
}
