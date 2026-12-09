<?php

return [
    'timezone' => env('DAILY_RIDE_TIMEZONE', 'Asia/Kolkata'),
    'advance_booking_window_days' => (int) env('DAILY_RIDE_ADVANCE_WINDOW_DAYS', 30),
    'seat_hold_minutes' => (int) env('DAILY_RIDE_SEAT_HOLD_MINUTES', 5),
    'default_turnaround_minutes' => (int) env('DAILY_RIDE_TURNAROUND_MINUTES', 15),
    'default_cutoff_minutes' => (int) env('DAILY_RIDE_CUTOFF_MINUTES', 15),

    'payment_methods' => [
        'pay_at_boarding' => (bool) env('DAILY_RIDE_PAY_AT_BOARDING', true),
        'pay_at_counter' => (bool) env('DAILY_RIDE_PAY_AT_COUNTER', true),
        'online_gateway' => !empty(env('RAZORPAY_KEY_ID')) && !empty(env('RAZORPAY_KEY_SECRET')),
    ],

    'cancellation_policy' => [
        'free_cancel_hours' => 2,
        'partial_fee_percent' => 20,
        'no_refund_minutes' => 30,
        'allow_cancel_before_departure_minutes' => 0,
    ],
];
