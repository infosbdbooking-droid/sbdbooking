<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyRideRouteStop extends Model
{
    protected $table = 'daily_ride_route_stops';

    protected $fillable = [
        'route_id',
        'stop_name',
        'stop_sequence',
        'pickup_allowed',
        'drop_allowed',
        'arrival_offset_minutes',
        'landmark',
        'lat',
        'lng',
    ];

    protected $casts = [
        'stop_sequence' => 'integer',
        'pickup_allowed' => 'boolean',
        'drop_allowed' => 'boolean',
        'arrival_offset_minutes' => 'integer',
        'lat' => 'float',
        'lng' => 'float',
    ];

    public function route(): BelongsTo
    {
        return $this->belongsTo(DailyRideRoute::class, 'route_id');
    }
}
