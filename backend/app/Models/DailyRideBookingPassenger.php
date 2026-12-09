<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyRideBookingPassenger extends Model
{
    protected $table = 'daily_ride_booking_passengers';

    protected $fillable = [
        'booking_id',
        'trip_id',
        'seat_number',
        'passenger_name',
        'mobile',
        'age',
        'gender',
        'pickup_point',
        'drop_point',
        'boarding_status',
        'boarded_at',
    ];

    protected $casts = [
        'age' => 'integer',
        'boarded_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(DailyRideBooking::class, 'booking_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(DailyRideTrip::class, 'trip_id');
    }
}
