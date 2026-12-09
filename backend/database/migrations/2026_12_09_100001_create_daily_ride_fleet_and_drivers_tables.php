<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('daily_ride_drivers')) {
            Schema::create('daily_ride_drivers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 120);
                $table->string('mobile', 20)->index();
                $table->string('license_number', 60)->nullable();
                $table->enum('status', ['active', 'inactive'])->default('active')->index();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vehicle_seat_layouts')) {
            Schema::create('vehicle_seat_layouts', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('car_id')->nullable();
                $table->string('name', 120);
                $table->unsignedTinyInteger('rows')->default(3);
                $table->unsignedTinyInteger('cols')->default(4);
                $table->enum('driver_position', ['right', 'left'])->default('right');
                $table->unsignedTinyInteger('registered_capacity')->default(5);
                $table->unsignedTinyInteger('passenger_capacity')->default(4);
                $table->unsignedTinyInteger('driver_seats')->default(1);
                $table->json('layout_json');
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->foreign('car_id')->references('id')->on('car')->nullOnDelete();
                $table->index('car_id');
            });
        }

        if (!Schema::hasTable('physical_vehicles')) {
            Schema::create('physical_vehicles', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('car_id');
                $table->string('registration_number', 40)->unique();
                $table->foreignId('driver_id')->nullable()->constrained('daily_ride_drivers')->nullOnDelete();
                $table->foreignId('seat_layout_id')->nullable()->constrained('vehicle_seat_layouts')->nullOnDelete();
                $table->unsignedTinyInteger('registered_seating_capacity')->default(5);
                $table->unsignedTinyInteger('bookable_passenger_capacity')->default(4);
                $table->unsignedTinyInteger('driver_seat_count')->default(1);
                $table->boolean('daily_rides_enabled')->default(true)->index();
                $table->enum('status', ['active', 'inactive'])->default('active')->index();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->foreign('car_id')->references('id')->on('car')->cascadeOnDelete();
                $table->index(['car_id', 'status']);
            });
        }

        if (Schema::hasTable('cab_orders') && !Schema::hasColumn('cab_orders', 'physical_vehicle_id')) {
            Schema::table('cab_orders', function (Blueprint $table) {
                $table->foreignId('physical_vehicle_id')->nullable()->after('car_id')
                    ->constrained('physical_vehicles')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cab_orders') && Schema::hasColumn('cab_orders', 'physical_vehicle_id')) {
            Schema::table('cab_orders', function (Blueprint $table) {
                $table->dropForeign(['physical_vehicle_id']);
                $table->dropColumn('physical_vehicle_id');
            });
        }
        Schema::dropIfExists('physical_vehicles');
        Schema::dropIfExists('vehicle_seat_layouts');
        Schema::dropIfExists('daily_ride_drivers');
    }
};
