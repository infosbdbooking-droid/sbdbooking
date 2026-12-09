<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyRideRoute extends Model
{
    protected $table = 'daily_ride_routes';

    protected $fillable = [
        'route_code',
        'route_name',
        'from_location',
        'from_lat',
        'from_lng',
        'to_location',
        'to_lat',
        'to_lng',
        'distance_km',
        'estimated_duration_minutes',
        'default_fare',
        'reverse_route_id',
        'status',
    ];

    protected $casts = [
        'from_lat' => 'float',
        'from_lng' => 'float',
        'to_lat' => 'float',
        'to_lng' => 'float',
        'distance_km' => 'float',
        'estimated_duration_minutes' => 'integer',
        'default_fare' => 'float',
    ];

    public function stops(): HasMany
    {
        return $this->hasMany(DailyRideRouteStop::class, 'route_id')->orderBy('stop_sequence');
    }

    public function reverseRoute(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverse_route_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DailyRideSchedule::class, 'route_id');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(DailyRideTrip::class, 'route_id');
    }

    public static function generateRouteCode(): string
    {
        $maxId = (int) static::max('id');
        return 'RTE-' . str_pad((string) ($maxId + 1), 3, '0', STR_PAD_LEFT);
    }
}
