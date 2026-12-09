<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CarController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\CabOrderController;
use App\Http\Controllers\Api\ChargeCalculationController;
use App\Http\Controllers\Api\SliderController;
use App\Http\Controllers\Api\ContactMessageController;
use App\Http\Controllers\Api\BlogController;
use App\Http\Controllers\Api\SeoPageController;
use App\Http\Controllers\Api\DailyRideApiController;
use App\Http\Controllers\CabOrderWebController;



/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Public Car endpoints (read-only)
Route::prefix('v1')->group(function () {
    Route::post('/loginOrRegister', [CustomerController::class, 'loginOrRegister']);
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::get('/cars', [CarController::class, 'index']);
    Route::get('/car-filter', [CarController::class, 'carFilter']);
    Route::get('/car-types', [CarController::class, 'carTypes']);
    Route::post('/carDetails', [CarController::class, 'carDetails']);
    Route::get('/sliders', [SliderController::class, 'getActiveSliders']);
    Route::post('/contact', [ContactMessageController::class, 'store']);

    // Blogs endpoints
    Route::get('/blogs', [BlogController::class, 'getActiveBlogs']);
    Route::get('/blogs/categories', [BlogController::class, 'getCategories']);
    Route::get('/blogs/{slug}', [BlogController::class, 'getBlogDetail']);
    Route::post('/blogs/{id}/comment', [BlogController::class, 'addComment']);

    // SEO landing pages endpoints
    Route::get('/seo-page/{slug}', [SeoPageController::class, 'getSeoPageDetail']);


    // Charge Calculation endpoints
    Route::post('/calculate-charges', [ChargeCalculationController::class, 'calculateCharges']);
    Route::get('/car/{id}/charges', [ChargeCalculationController::class, 'getCarCharges']);

    // ── Cab Orders ──────────────────────────────────────────────────────────
    // Place order (public – guest or logged-in customer)
    Route::post('/cab-orders', [CabOrderController::class, 'placeOrder']);

    // Order detail (public read, ownership checked if token present)
    Route::get('/cab-orders/{orderNumber}', [CabOrderController::class, 'orderDetail']);
    Route::get('/invoice/{id}', [CabOrderWebController::class, 'downloadInvoice']);

    // Authenticated customer routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/cab-orders',                          [CabOrderController::class, 'myOrders']);
        Route::post('/cab-orders/{orderNumber}/cancel',    [CabOrderController::class, 'cancelOrder']);
    });

    // ── Daily Rides & Individual Seat Booking APIs ──────────────────────────
    Route::prefix('daily-rides')->group(function () {
        Route::get('/routes', [DailyRideApiController::class, 'routes']);
        Route::get('/dates', [DailyRideApiController::class, 'availableDates']);
        Route::get('/trips', [DailyRideApiController::class, 'trips']);
        Route::get('/trips/{id}', [DailyRideApiController::class, 'tripDetail']);
        Route::get('/trips/{id}/seat-availability', [DailyRideApiController::class, 'seatAvailability']);
        Route::get('/seat-layouts/{id}', [DailyRideApiController::class, 'seatLayout']);
        Route::post('/calculate-fare', [DailyRideApiController::class, 'calculateFare']);

        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/holds', [DailyRideApiController::class, 'holdSeats']);
            Route::post('/holds/release', [DailyRideApiController::class, 'releaseSeats']);
            Route::post('/bookings', [DailyRideApiController::class, 'createBooking']);
            Route::post('/bookings/{bookingNumber}/confirm-payment', [DailyRideApiController::class, 'confirmPayment']);
            Route::post('/bookings/{bookingNumber}/cancel', [DailyRideApiController::class, 'cancelBooking']);
        });

        Route::get('/bookings/{bookingNumber}', [DailyRideApiController::class, 'bookingDetail']);
        Route::get('/bookings/{bookingNumber}/ticket', [DailyRideApiController::class, 'downloadTicket']);
        Route::get('/bookings/{bookingNumber}/cancellation-preview', [DailyRideApiController::class, 'cancellationPreview']);
        Route::middleware('auth:sanctum')->get('/my-bookings', [DailyRideApiController::class, 'myBookings']);
        Route::get('/trips/{id}/passengers', [DailyRideApiController::class, 'passengerList']);
    });
});
