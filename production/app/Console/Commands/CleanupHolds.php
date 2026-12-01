<?php

namespace App\Console\Commands;

use App\Services\Booking\HoldService;
use Illuminate\Console\Command;

class CleanupHolds extends Command
{
    protected $signature = 'holds:cleanup';

    protected $description = 'Remove expired slot holds (housekeeping only: expired holds never block anybody).';

    public function handle(HoldService $holds): int
    {
        $this->info('Removed '.$holds->cleanupExpired().' expired hold(s).');

        return self::SUCCESS;
    }
}
