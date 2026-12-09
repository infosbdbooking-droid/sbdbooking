<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('daily_ride_routes')) {
            Schema::create('daily_ride_routes', function (Blueprint $table) {
                $table->id();
                $table->string('route_code', 30)->unique();
                $table->string('route_name', 150);
                $table->string('from_location', 150);
                $table->string('to_location', 150);
                $table->decimal('distance_km', 8, 2)->default(0);
                $table->unsignedInteger('estimated_duration_minutes')->default(60);
                $table->decimal('default_fare', 10, 2)->default(0);
                $table->unsignedBigInteger('reverse_route_id')->nullable();
                $table->enum('status', ['active', 'inactive'])->default('active')->index();
                $table->timestamps();

                $table->foreign('reverse_route_id')->references('id')->on('daily_ride_routes')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('daily_ride_route_stops')) {
            Schema::create('daily_ride_route_stops', function (Blueprint $table) {
                $table->id();
                $table->foreignId('route_id')->constrained('daily_ride_routes')->cascadeOnDelete();
                $table->string('stop_name', 150);
                $table->unsignedSmallInteger('stop_sequence')->default(1);
                $table->boolean('pickup_allowed')->default(true);
                $table->boolean('drop_allowed')->default(true);
                $table->unsignedInteger('arrival_offset_minutes')->default(0);
                $table->string('landmark', 255)->nullable();
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->timestamps();

                $table->index(['route_id', 'stop_sequence']);
            });
        }

        if (!Schema::hasTable('daily_ride_schedules')) {
            Schema::create('daily_ride_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('schedule_code', 30)->unique();
                $table->string('schedule_name', 150);
                $table->foreignId('route_id')->constrained('daily_ride_routes')->cascadeOnDelete();
                $table->unsignedInteger('car_id');
                $table->foreignId('physical_vehicle_id')->constrained('physical_vehicles')->cascadeOnDelete();
                $table->foreignId('driver_id')->nullable()->constrained('daily_ride_drivers')->nullOnDelete();
                $table->time('departure_time');
                $table->time('arrival_time');
                $table->unsignedSmallInteger('passenger_capacity');
                $table->decimal('fare_per_seat', 10, 2);
                $table->unsignedSmallInteger('booking_cutoff_minutes')->default(15);
                $table->enum('frequency', ['daily', 'weekly', 'one_time'])->default('daily')->index();
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->boolean('no_end_date')->default(true);
                $table->boolean('online_booking_enabled')->default(true);
                $table->enum('status', ['active', 'paused', 'inactive'])->default('active')->index();
                $table->unsignedSmallInteger('advance_window_days')->default(30);
                $table->unsignedBigInteger('parent_schedule_id')->nullable();
                $table->timestamps();

                $table->foreign('car_id')->references('id')->on('car')->cascadeOnDelete();
                $table->foreign('parent_schedule_id')->references('id')->on('daily_ride_schedules')->nullOnDelete();
                $table->index(['physical_vehicle_id', 'status']);
                $table->index(['driver_id', 'status']);
            });
        }

        if (!Schema::hasTable('daily_ride_schedule_days')) {
            Schema::create('daily_ride_schedule_days', function (Blueprint $table) {
                $table->id();
                $table->foreignId('schedule_id')->constrained('daily_ride_schedules')->cascadeOnDelete();
                $table->unsignedTinyInteger('weekday'); // 1=Mon ... 7=Sun
                $table->timestamps();

                $table->unique(['schedule_id', 'weekday'], 'uniq_schedule_weekday');
            });
        }

        if (!Schema::hasTable('daily_ride_schedule_exceptions')) {
            Schema::create('daily_ride_schedule_exceptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('schedule_id')->constrained('daily_ride_schedules')->cascadeOnDelete();
                $table->date('exception_date');
                $table->enum('action', ['skip', 'override_vehicle', 'override_driver', 'override_time', 'cancelled'])->default('skip');
                $table->foreignId('replacement_vehicle_id')->nullable()->constrained('physical_vehicles')->nullOnDelete();
                $table->foreignId('replacement_driver_id')->nullable()->constrained('daily_ride_drivers')->nullOnDelete();
                $table->time('override_departure_time')->nullable();
                $table->time('override_arrival_time')->nullable();
                $table->string('reason', 255)->nullable();
                $table->unsignedInteger('affected_bookings_count')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['schedule_id', 'exception_date'], 'uniq_schedule_exception_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_ride_schedule_exceptions');
        Schema::dropIfExists('daily_ride_schedule_days');
        Schema::dropIfExists('daily_ride_schedules');
        Schema::dropIfExists('daily_ride_route_stops');
        Schema::dropIfExists('daily_ride_routes');
    }
};
