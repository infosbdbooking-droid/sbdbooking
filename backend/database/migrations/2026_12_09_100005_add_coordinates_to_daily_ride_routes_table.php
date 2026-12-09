<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_ride_routes', function (Blueprint $table) {
            if (!Schema::hasColumn('daily_ride_routes', 'from_lat')) {
                $table->decimal('from_lat', 10, 7)->nullable()->after('from_location');
            }
            if (!Schema::hasColumn('daily_ride_routes', 'from_lng')) {
                $table->decimal('from_lng', 10, 7)->nullable()->after('from_lat');
            }
            if (!Schema::hasColumn('daily_ride_routes', 'to_lat')) {
                $table->decimal('to_lat', 10, 7)->nullable()->after('to_location');
            }
            if (!Schema::hasColumn('daily_ride_routes', 'to_lng')) {
                $table->decimal('to_lng', 10, 7)->nullable()->after('to_lat');
            }
        });
    }

    public function down(): void
    {
        Schema::table('daily_ride_routes', function (Blueprint $table) {
            $cols = array_filter(['from_lat', 'from_lng', 'to_lat', 'to_lng'], fn ($c) => Schema::hasColumn('daily_ride_routes', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
