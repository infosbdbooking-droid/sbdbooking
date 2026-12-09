<?php

namespace App\Console\Commands;

use App\Services\DailyRides\TripGenerationService;
use Illuminate\Console\Command;

class GenerateDailyRideTripsCommand extends Command
{
    protected $signature = 'daily-rides:generate-trips {--days= : Override rolling advance window days}';

    protected $description = 'Idempotently generate date-wise daily ride trips and seat inventories for all active recurring schedules.';

    public function handle(TripGenerationService $tripGenerationService): int
    {
        $days = $this->option('days') ? (int) $this->option('days') : null;
        $released = $tripGenerationService->releaseExpiredHolds();
        $res = $tripGenerationService->generateAllActiveSchedules($days);

        $this->info("Expired holds released: {$released}");
        $this->info("Trips created: {$res['created']}, skipped (already existing): {$res['skipped']}");

        if (!empty($res['errors'])) {
            foreach ($res['errors'] as $err) {
                $this->error($err);
            }
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
