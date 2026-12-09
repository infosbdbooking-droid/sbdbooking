<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('daily_ride_trips')) {
            Schema::create('daily_ride_trips', function (Blueprint $table) {
                $table->id();
                $table->string('trip_code', 30)->unique();
                $table->foreignId('schedule_id')->nullable()->constrained('daily_ride_schedules')->nullOnDelete();
                $table->foreignId('route_id')->constrained('daily_ride_routes')->cascadeOnDelete();
                $table->unsignedInteger('car_id');
                $table->foreignId('physical_vehicle_id')->constrained('physical_vehicles')->cascadeOnDelete();
                $table->foreignId('driver_id')->nullable()->constrained('daily_ride_drivers')->nullOnDelete();
                $table->foreignId('seat_layout_id')->nullable()->constrained('vehicle_seat_layouts')->nullOnDelete();
                $table->date('journey_date')->index();
                $table->time('departure_time');
                $table->time('arrival_time');
                $table->decimal('fare_per_seat', 10, 2);
                $table->unsignedSmallInteger('booking_cutoff_minutes')->default(15);
                $table->unsignedSmallInteger('total_passenger_seats')->default(0);
                $table->unsignedSmallInteger('booked_seats_count')->default(0);
                $table->unsignedSmallInteger('held_seats_count')->default(0);
                $table->unsignedSmallInteger('available_seats_count')->default(0);
                $table->decimal('revenue_amount', 12, 2)->default(0);
                $table->enum('trip_status', ['scheduled', 'ready_for_departure', 'in_transit', 'completed', 'cancelled'])
                    ->default('scheduled')->index();
                $table->boolean('online_booking_enabled')->default(true);
                $table->boolean('is_custom_modified')->default(false);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->foreign('car_id')->references('id')->on('car')->cascadeOnDelete();
                $table->unique(['schedule_id', 'journey_date'], 'uniq_schedule_journey_date');
                $table->index(['journey_date', 'trip_status']);
                $table->index(['physical_vehicle_id', 'journey_date']);
                $table->index(['route_id', 'journey_date']);
            });
        }

        if (!Schema::hasTable('daily_ride_trip_seats')) {
            Schema::create('daily_ride_trip_seats', function (Blueprint $table) {
                $table->id();
                $table->foreignId('trip_id')->constrained('daily_ride_trips')->cascadeOnDelete();
                $table->string('seat_number', 15);
                $table->unsignedTinyInteger('row_index')->default(0);
                $table->unsignedTinyInteger('col_index')->default(0);
                $table->enum('seat_section', ['front', 'middle', 'rear'])->default('middle');
                $table->enum('status', ['available', 'held', 'booked', 'disabled'])->default('available')->index();
                $table->string('hold_token', 80)->nullable()->index();
                $table->timestamp('hold_expires_at')->nullable()->index();
                $table->unsignedBigInteger('booking_id')->nullable()->index();
                $table->unsignedBigInteger('passenger_id')->nullable();
                $table->unsignedSmallInteger('from_stop_seq')->nullable();
                $table->unsignedSmallInteger('to_stop_seq')->nullable();
                $table->timestamps();

                $table->unique(['trip_id', 'seat_number'], 'uniq_trip_seat');
                $table->index(['trip_id', 'status']);
            });
        }

        if (!Schema::hasTable('daily_ride_bookings')) {
            Schema::create('daily_ride_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_number', 40)->unique();
                $table->foreignId('trip_id')->constrained('daily_ride_trips')->cascadeOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('customer_name', 150);
                $table->string('customer_mobile', 25)->index();
                $table->foreignId('pickup_stop_id')->nullable()->constrained('daily_ride_route_stops')->nullOnDelete();
                $table->foreignId('drop_stop_id')->nullable()->constrained('daily_ride_route_stops')->nullOnDelete();
                $table->string('pickup_point', 200);
                $table->string('drop_point', 200);
                $table->json('seat_numbers_json');
                $table->unsignedSmallInteger('passenger_count')->default(1);
                $table->decimal('fare_per_seat', 10, 2);
                $table->decimal('total_fare', 10, 2);
                $table->decimal('paid_amount', 10, 2)->default(0);
                $table->decimal('refunded_amount', 10, 2)->default(0);
                $table->enum('booking_source', ['admin', 'website', 'phone', 'counter'])->default('admin')->index();
                $table->enum('payment_method', ['cash', 'upi', 'online', 'pay_at_boarding'])->default('cash');
                $table->enum('payment_status', ['pending', 'paid', 'failed', 'refunded', 'partially_refunded'])->default('pending')->index();
                $table->enum('booking_status', ['pending', 'confirmed', 'cancelled', 'completed', 'expired', 'no_show'])->default('pending')->index();
                $table->string('hold_token', 80)->nullable()->index();
                $table->timestamp('hold_expires_at')->nullable();
                $table->string('payment_reference', 120)->nullable()->unique();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['trip_id', 'booking_status']);
            });
        }

        if (!Schema::hasTable('daily_ride_booking_passengers')) {
            Schema::create('daily_ride_booking_passengers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('daily_ride_bookings')->cascadeOnDelete();
                $table->foreignId('trip_id')->constrained('daily_ride_trips')->cascadeOnDelete();
                $table->string('seat_number', 15);
                $table->string('passenger_name', 150);
                $table->string('mobile', 25);
                $table->unsignedTinyInteger('age')->nullable();
                $table->enum('gender', ['male', 'female', 'other'])->nullable();
                $table->string('pickup_point', 200);
                $table->string('drop_point', 200);
                $table->enum('boarding_status', ['pending', 'boarded', 'dropped', 'no_show'])->default('pending')->index();
                $table->timestamp('boarded_at')->nullable();
                $table->timestamps();

                $table->index(['trip_id', 'seat_number']);
            });
        }

        if (!Schema::hasTable('daily_ride_payments')) {
            Schema::create('daily_ride_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained('daily_ride_bookings')->cascadeOnDelete();
                $table->string('receipt_number', 40)->unique();
                $table->decimal('amount', 10, 2);
                $table->string('payment_method', 50);
                $table->string('transaction_id', 120)->nullable()->index();
                $table->enum('payment_status', ['pending', 'paid', 'failed', 'refunded', 'partially_refunded'])->default('paid');
                $table->boolean('is_refund')->default(false);
                $table->text('notes')->nullable();
                $table->string('recorded_by', 100)->default('Admin');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('daily_ride_audit_logs')) {
            Schema::create('daily_ride_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('entity_type', 60)->index();
                $table->unsignedBigInteger('entity_id')->index();
                $table->string('action', 80);
                $table->text('description');
                $table->json('payload_json')->nullable();
                $table->string('performed_by', 120)->default('System');
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_ride_audit_logs');
        Schema::dropIfExists('daily_ride_payments');
        Schema::dropIfExists('daily_ride_booking_passengers');
        Schema::dropIfExists('daily_ride_bookings');
        Schema::dropIfExists('daily_ride_trip_seats');
        Schema::dropIfExists('daily_ride_trips');
    }
};
