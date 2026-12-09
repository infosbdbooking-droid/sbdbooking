<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyRidePayment extends Model
{
    protected $table = 'daily_ride_payments';

    protected $fillable = [
        'booking_id',
        'receipt_number',
        'amount',
        'payment_method',
        'transaction_id',
        'payment_status',
        'is_refund',
        'notes',
        'recorded_by',
    ];

    protected $casts = [
        'amount' => 'float',
        'is_refund' => 'boolean',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(DailyRideBooking::class, 'booking_id');
    }

    public static function generateReceiptNumber(): string
    {
        $tz = config('daily_rides.timezone', 'Asia/Kolkata');
        $date = now($tz)->format('Ymd');
        $maxId = (int) static::max('id');
        return 'DRP-' . $date . '-' . str_pad((string) ($maxId + 1), 4, '0', STR_PAD_LEFT);
    }
}
