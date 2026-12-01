<?php

namespace App\Console\Commands;

use App\Support\Preflight;
use Illuminate\Console\Command;

class AppPreflight extends Command
{
    protected $signature = 'app:preflight';

    protected $description = 'Check that this installation is healthy (exit code 1 when something is wrong).';

    public function handle(Preflight $preflight): int
    {
        foreach ($preflight->checks() as $c) {
            $mark = ['ok' => 'OK  ', 'warn' => 'WARN', 'fail' => 'FAIL'][$c['level']];
            $this->line("[{$mark}] {$c['label']}".($c['detail'] !== '' && $c['level'] !== 'ok' ? " - {$c['detail']}" : ''));
        }

        return $preflight->failed() ? self::FAILURE : self::SUCCESS;
    }
}
