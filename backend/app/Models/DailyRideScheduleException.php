<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyRideScheduleException extends Model
{
    protected $table = 'daily_ride_schedule_exceptions';

    protected $fillable = [
        'schedule_id',
        'exception_date',
        'action',
        'replacement_vehicle_id',
        'replacement_driver_id',
        'override_departure_time',
        'override_arrival_time',
        'reason',
        'affected_bookings_count',
        'created_by',
    ];

    protected $casts = [
        'exception_date' => 'date:Y-m-d',
        'affected_bookings_count' => 'integer',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DailyRideSchedule::class, 'schedule_id');
    }

    public function replacementVehicle(): BelongsTo
    {
        return $this->belongsTo(PhysicalVehicle::class, 'replacement_vehicle_id');
    }

    public function replacementDriver(): BelongsTo
    {
        return $this->belongsTo(DailyRideDriver::class, 'replacement_driver_id');
    }
}
