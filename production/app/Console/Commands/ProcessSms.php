<?php

namespace App\Console\Commands;

use App\Services\Sms\SmsOutbox;
use Illuminate\Console\Command;

class ProcessSms extends Command
{
    protected $signature = 'sms:process';

    protected $description = 'Send the SMS that are due (retries included). Run every minute by the scheduler.';

    public function handle(SmsOutbox $outbox): int
    {
        $this->info('Sent '.$outbox->process().' SMS.');

        return self::SUCCESS;
    }
}
