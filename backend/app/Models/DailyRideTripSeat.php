<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyRideTripSeat extends Model
{
    protected $table = 'daily_ride_trip_seats';

    protected $fillable = [
        'trip_id',
        'seat_number',
        'row_index',
        'col_index',
        'seat_section',
        'status',
        'hold_token',
        'hold_expires_at',
        'booking_id',
        'passenger_id',
        'from_stop_seq',
        'to_stop_seq',
    ];

    protected $casts = [
        'row_index' => 'integer',
        'col_index' => 'integer',
        'hold_expires_at' => 'datetime',
        'from_stop_seq' => 'integer',
        'to_stop_seq' => 'integer',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(DailyRideTrip::class, 'trip_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(DailyRideBooking::class, 'booking_id');
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(DailyRideBookingPassenger::class, 'passenger_id');
    }
}
