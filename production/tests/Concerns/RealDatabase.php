<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;

/**
 * For tests that start other PHP processes: the data must be REALLY committed (no wrapping transaction),
 * so the schema is rebuilt before the test and again after it (nothing is left behind for other tests).
 */
trait RealDatabase
{
    protected function setUpRealDatabase(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->seedBase();
    }

    protected function tearDownRealDatabase(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
    }
}
