<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyRideBooking extends Model
{
    protected $table = 'daily_ride_bookings';

    protected $fillable = [
        'booking_number',
        'trip_id',
        'customer_id',
        'customer_name',
        'customer_mobile',
        'pickup_stop_id',
        'drop_stop_id',
        'pickup_point',
        'drop_point',
        'seat_numbers_json',
        'passenger_count',
        'fare_per_seat',
        'total_fare',
        'paid_amount',
        'refunded_amount',
        'booking_source',
        'payment_method',
        'payment_status',
        'booking_status',
        'hold_token',
        'hold_expires_at',
        'payment_reference',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'seat_numbers_json' => 'array',
        'passenger_count' => 'integer',
        'fare_per_seat' => 'float',
        'total_fare' => 'float',
        'paid_amount' => 'float',
        'refunded_amount' => 'float',
        'hold_expires_at' => 'datetime',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(DailyRideTrip::class, 'trip_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function pickupStop(): BelongsTo
    {
        return $this->belongsTo(DailyRideRouteStop::class, 'pickup_stop_id');
    }

    public function dropStop(): BelongsTo
    {
        return $this->belongsTo(DailyRideRouteStop::class, 'drop_stop_id');
    }

    public function passengers(): HasMany
    {
        return $this->hasMany(DailyRideBookingPassenger::class, 'booking_id')->orderBy('seat_number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DailyRidePayment::class, 'booking_id')->orderByDesc('created_at');
    }

    public function seats(): HasMany
    {
        return $this->hasMany(DailyRideTripSeat::class, 'booking_id');
    }

    public static function generateBookingNumber(): string
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $date = now($tz)->format('Ymd');
        $maxId = (int) static::max('id');
        return 'DRB-' . $date . '-' . str_pad((string) ($maxId + 1), 4, '0', STR_PAD_LEFT);
    }
}
