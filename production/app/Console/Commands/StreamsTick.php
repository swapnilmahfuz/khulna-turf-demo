<?php

namespace App\Console\Commands;

use App\Services\Streaming\BroadcastService;
use Illuminate\Console\Command;

class StreamsTick extends Command
{
    protected $signature = 'streams:tick';

    protected $description = 'Start the YouTube broadcast of the current slot and end the ones that are over (runs every minute).';

    public function handle(BroadcastService $broadcasts): int
    {
        $r = $broadcasts->tick();
        $this->info("started {$r['started']}, ended {$r['ended']}, failed {$r['failed']}");

        return self::SUCCESS;
    }
}
