<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyRideDriver extends Model
{
    protected $table = 'daily_ride_drivers';

    protected $fillable = [
        'user_id',
        'name',
        'mobile',
        'license_number',
        'status',
        'notes',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function physicalVehicles(): HasMany
    {
        return $this->hasMany(PhysicalVehicle::class, 'driver_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DailyRideSchedule::class, 'driver_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(DailyRideTrip::class, 'driver_id');
    }
}
