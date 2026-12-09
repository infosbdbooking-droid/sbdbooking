<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyRideSchedule extends Model
{
    protected $table = 'daily_ride_schedules';

    protected $fillable = [
        'schedule_code',
        'schedule_name',
        'route_id',
        'car_id',
        'physical_vehicle_id',
        'driver_id',
        'departure_time',
        'arrival_time',
        'passenger_capacity',
        'fare_per_seat',
        'booking_cutoff_minutes',
        'frequency',
        'start_date',
        'end_date',
        'no_end_date',
        'online_booking_enabled',
        'status',
        'advance_window_days',
        'parent_schedule_id',
    ];

    protected $casts = [
        'passenger_capacity' => 'integer',
        'fare_per_seat' => 'float',
        'booking_cutoff_minutes' => 'integer',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'no_end_date' => 'boolean',
        'online_booking_enabled' => 'boolean',
        'advance_window_days' => 'integer',
    ];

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

    public function days(): HasMany
    {
        return $this->hasMany(DailyRideScheduleDay::class, 'schedule_id')->orderBy('weekday');
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(DailyRideScheduleException::class, 'schedule_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(DailyRideTrip::class, 'schedule_id');
    }

    public function parentSchedule(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_schedule_id');
    }

    public static function generateScheduleCode(): string
    {
        $maxId = (int) static::max('id');
        return 'SCH-' . str_pad((string) ($maxId + 1), 3, '0', STR_PAD_LEFT);
    }
}
