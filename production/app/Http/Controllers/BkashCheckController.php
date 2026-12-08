<?php

namespace App\Http\Controllers;

use App\Services\Online\BkashGateway;
use App\Services\Online\PaymentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The bKash sandbox check as a page (the host has no SSH, so the artisan command cannot be used there). Owner only, sandbox keys only. */
class BkashCheckController extends Controller
{
    public function index(): View
    {
        return view('admin.bkash', ['driver' => PaymentSettings::driver(), 'sandbox' => (bool) config('payment.bkash.sandbox'), 'configured' => (new BkashGateway)->configured(), 'result' => session('bkash_result')]);
    }

    public function run(Request $request, string $action, BkashGateway $g): RedirectResponse
    {
        abort_unless(in_array($action, ['token', 'create', 'query', 'execute', 'search'], true), 404);
        if (! config('payment.bkash.sandbox')) {
            return back()->withErrors(['bkash' => 'These are LIVE keys. This check only runs with sandbox keys (BKASH_SANDBOX=true).']);
        }
        if (! $g->configured()) {
            return back()->withErrors(['bkash' => 'Set BKASH_APP_KEY, BKASH_APP_SECRET, BKASH_USERNAME and BKASH_PASSWORD in .env first.']);
        }
        $data = $request->validate(['amount' => ['nullable', 'integer', 'min:1', 'max:1000'], 'payment_id' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]*$/'], 'trx_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]*$/']]);
        try {
            $out = match ($action) {
                'token' => ['token received' => $g->token() !== ''],
                'create' => (function () use ($g, $data) {
                    $r = $g->init(['tran_id' => 'KTCHECK'.strtoupper(Str::random(8)), 'amount' => (int) ($data['amount'] ?? 10), 'name' => 'Sandbox check', 'mobile' => '01711111111', 'token' => str_repeat('c', 40), 'success_url' => '', 'fail_url' => '', 'cancel_url' => '', 'ipn_url' => '']);

                    return ['paymentID' => $r['session_key'], 'bkashURL (open it and pay with a sandbox wallet)' => $r['redirect_url']];
                })(),
                'query' => $g->query((string) ($data['payment_id'] ?? '')),
                'execute' => $g->execute((string) ($data['payment_id'] ?? '')),
                'search' => $g->search((string) ($data['trx_id'] ?? '')),
            };
        } catch (\Throwable $e) {
            return back()->withErrors(['bkash' => $e->getMessage()]);
        }
        unset($out['_http']);

        return back()->with('bkash_result', ['step' => $action, 'data' => $out])->withInput();
    }
}
