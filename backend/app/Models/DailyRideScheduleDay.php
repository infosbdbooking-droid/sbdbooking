<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyRideScheduleDay extends Model
{
    protected $table = 'daily_ride_schedule_days';

    protected $fillable = [
        'schedule_id',
        'weekday',
    ];

    protected $casts = [
        'weekday' => 'integer',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DailyRideSchedule::class, 'schedule_id');
    }
}
