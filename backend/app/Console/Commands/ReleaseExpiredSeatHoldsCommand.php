<?php

namespace App\Console\Commands;

use App\Services\DailyRides\TripGenerationService;
use Illuminate\Console\Command;

class ReleaseExpiredSeatHoldsCommand extends Command
{
    protected $signature = 'daily-rides:release-expired-holds';

    protected $description = 'Release expired temporary seat holds and mark unpaid expired pending bookings.';

    public function handle(TripGenerationService $tripGenerationService): int
    {
        $released = $tripGenerationService->releaseExpiredHolds();
        $this->info("Released {$released} expired seat hold(s).");
        return self::SUCCESS;
    }
}
