<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Fake payment gateway (test only)</title>
<style>body{font:18px/1.5 system-ui,Arial,sans-serif;background:#fffbe6;color:#222;margin:0}main{max-width:520px;margin:0 auto;padding:24px 16px}.warn{background:#C0152B;color:#fff;padding:10px 14px;border-radius:10px;font-weight:700}button{display:block;width:100%;min-height:52px;margin:10px 0;border:0;border-radius:12px;font-size:18px;font-weight:700;cursor:pointer}.ok{background:#1F8A4C;color:#fff}.no{background:#C0152B;color:#fff}.gr{background:#888;color:#fff}.am{background:#E6A100;color:#222}</style></head><body><main>
<p class="warn">FAKE payment gateway: for testing only. No real money.</p>
<h1>Pay ৳{{ number_format($c->amount) }}</h1><p>Slot {{ $c->slot_date }} #{{ $c->slot_no }} · transaction {{ $c->tran_id }}</p>
<form method="post" action="{{ route('pay.fake.press', [$c->token, 'success']) }}">@csrf<button class="ok">Pay successfully</button></form>
<form method="post" action="{{ route('pay.fake.press', [$c->token, 'fail']) }}">@csrf<button class="no">Payment fails</button></form>
<form method="post" action="{{ route('pay.fake.press', [$c->token, 'cancel']) }}">@csrf<button class="gr">Cancel</button></form>
<form method="post" action="{{ route('pay.fake.press', [$c->token, 'wrong_amount']) }}">@csrf<button class="am">Gateway takes a different amount (test)</button></form>
</main></body></html>
