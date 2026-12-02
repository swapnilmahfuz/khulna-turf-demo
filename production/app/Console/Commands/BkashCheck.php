<?php

namespace App\Console\Commands;

use App\Services\Online\BkashGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Walks through the bKash sandbox by hand, one step at a time, and prints what bKash answered (secrets hidden).
 * Use it the day the sandbox keys arrive:  php artisan bkash:check   then   --payment=ID   then   --payment=ID --execute   then   --trx=ID.
 */
class BkashCheck extends Command
{
    protected $signature = 'bkash:check {--amount=10 : taka for the test payment} {--payment= : a paymentID from the first step} {--execute : finish that payment (after the customer has paid in the sandbox)} {--trx= : look a finished payment up by its trxID} {--live : allow this with live (not sandbox) keys}';

    protected $description = 'Step-by-step check of the bKash keys and the payment steps against the sandbox.';

    public function handle(BkashGateway $g): int
    {
        if (! config('payment.bkash.sandbox') && ! $this->option('live')) {
            $this->error('These are LIVE keys (BKASH_SANDBOX=false). This check would use real money. Add --live only if you really mean it.');

            return self::FAILURE;
        }
        if (! $g->configured()) {
            $this->error('Set BKASH_APP_KEY, BKASH_APP_SECRET, BKASH_USERNAME and BKASH_PASSWORD in .env first.');

            return self::FAILURE;
        }
        $this->line('Mode: '.(config('payment.bkash.sandbox') ? 'SANDBOX' : 'LIVE').'   Address: '.(config('payment.bkash.sandbox') ? config('payment.bkash.sandbox_url') : config('payment.bkash.live_url')));
        try {
            $this->step('1. Token', fn () => ['token received' => $g->token() !== '']);
            if ($trx = (string) $this->option('trx')) {
                return $this->show('Search transaction', $g->search($trx));
            }
            if ($id = (string) $this->option('payment')) {
                $this->show('Payment status', $g->query($id));
                if ($this->option('execute')) {
                    return $this->show('Execute', $g->execute($id));
                }
                $this->comment('Not executed. After the customer has paid in the sandbox, run again with --execute.');

                return self::SUCCESS;
            }
            $invoice = 'KTCHECK'.strtoupper(Str::random(8));
            $init = $g->init(['tran_id' => $invoice, 'amount' => (int) $this->option('amount'), 'name' => 'Sandbox check', 'mobile' => '01711111111', 'token' => str_repeat('c', 40), 'success_url' => '', 'fail_url' => '', 'cancel_url' => '', 'ipn_url' => '']);
            $this->info('2. Payment created.  paymentID: '.$init['session_key']);
            $this->line('   Open this address in a browser and pay with a sandbox test wallet:');
            $this->line('   '.$init['redirect_url']);
            $this->comment('   Then:  php artisan bkash:check --payment='.$init['session_key'].' --execute');
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function step(string $title, callable $fn): void
    {
        $this->info($title.': '.json_encode($fn()));
    }

    private function show(string $title, array $r): int
    {
        unset($r['_http']);
        $this->info($title.':');
        foreach ($r as $k => $v) {
            $this->line(sprintf('   %-26s %s', $k, is_scalar($v) || $v === null ? (string) $v : json_encode($v)));
        }

        return ($r['statusCode'] ?? '0000') === '0000' ? self::SUCCESS : self::FAILURE;
    }
}
