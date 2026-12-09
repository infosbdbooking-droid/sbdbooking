<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            ['title' => 'daily_rides', 'route_prefix' => 'dailyRides'],
            ['title' => 'daily_rides_manage_routes', 'route_prefix' => null],
            ['title' => 'daily_rides_manage_schedules', 'route_prefix' => null],
            ['title' => 'daily_rides_manage_trips', 'route_prefix' => null],
            ['title' => 'daily_rides_book_seats', 'route_prefix' => null],
            ['title' => 'daily_rides_cancel_bookings', 'route_prefix' => null],
            ['title' => 'daily_rides_manage_payments', 'route_prefix' => null],
            ['title' => 'daily_rides_process_refunds', 'route_prefix' => null],
            ['title' => 'daily_rides_view_reports', 'route_prefix' => null],
        ];

        $adminRoleId = DB::table('roles')->whereRaw('LOWER(title) = ?', ['admin'])->value('id') ?? 1;

        foreach ($permissions as $perm) {
            $permId = DB::table('permissions')->where('title', $perm['title'])->value('id');
            if (!$permId) {
                $permId = DB::table('permissions')->insertGetId([
                    'title' => $perm['title'],
                    'route_prefix' => $perm['route_prefix'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $exists = DB::table('permission_role')
                ->where('role_id', $adminRoleId)
                ->where('permission_id', $permId)
                ->exists();

            if (!$exists) {
                DB::table('permission_role')->insert([
                    'role_id' => $adminRoleId,
                    'permission_id' => $permId,
                ]);
            }
        }

        Cache::forget('vendor_route_ability_map');
    }

    public function down(): void
    {
        $titles = [
            'daily_rides',
            'daily_rides_manage_routes',
            'daily_rides_manage_schedules',
            'daily_rides_manage_trips',
            'daily_rides_book_seats',
            'daily_rides_cancel_bookings',
            'daily_rides_manage_payments',
            'daily_rides_process_refunds',
            'daily_rides_view_reports',
        ];

        foreach ($titles as $title) {
            $permId = DB::table('permissions')->where('title', $title)->value('id');
            if ($permId) {
                DB::table('permission_role')->where('permission_id', $permId)->delete();
                DB::table('permissions')->where('id', $permId)->delete();
            }
        }

        Cache::forget('vendor_route_ability_map');
    }
};
