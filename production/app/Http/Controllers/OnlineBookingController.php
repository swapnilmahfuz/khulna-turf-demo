<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Services\Online\FakeGateway;
use App\Services\Online\OnlineBookingService;
use App\Services\Online\PaymentSettings;
use App\Services\Settings;
use App\Support\BusinessClock;
use App\Support\OpenPayments;
use App\Support\Qr;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The public online booking pages (R37). Only the customer's own secret links ever show a name, mobile or amount. */
class OnlineBookingController extends Controller
{
    private function contact(Settings $settings): array
    {
        $phone = trim((string) $settings->get('contact_phone'));

        return ['phone' => $phone, 'tel' => preg_replace('/[^0-9+]/', '', $phone)];
    }

    public function form(Request $request, string $date, int $slot, OnlineBookingService $online, Settings $settings): View|Response|RedirectResponse
    {
        // R77: pressed Back from the payment page? This slot is held for THIS browser's own open payment: show it, with Continue and Cancel, instead of "taken".
        foreach ($online->openList(OpenPayments::tokens($request)) as $c) {
            if ($c->slot_date === $date && (int) $c->slot_no === $slot) {
                return response()->view('online.open', ['c' => $c, 'contact' => $this->contact($settings), 'live' => false])->header('Cache-Control', 'no-store, private');
            }
        }
        $a = $online->availability();
        try {
            $q = $a['open'] ? $online->quote($date, $slot) : null;
        } catch (BookingException $e) {
            return redirect('/')->with('public_notice', $e->getMessage());
        }

        // R79: online booking is off: the card says why and whom to call; it also names the slot the customer pressed, so he can tell it on the phone
        $picked = null;
        if (! $a['open'] && $slot >= 1 && $slot <= 16 && date('Y-m-d', strtotime($date)) === $date) {
            $l = app(BusinessClock::class)->slotLabels($slot);
            $picked = ['date' => CarbonImmutable::parse($date)->format('l, j F Y'), 'start' => $l['start'], 'end' => $l['end']];
        }

        return response()->view('online.form', ['a' => $a, 'q' => $q, 'picked' => $picked, 'contact' => $this->contact($settings), 'live' => false])->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $request, OnlineBookingService $online): RedirectResponse
    {
        if ($request->filled('website')) {   // a hidden field only robots fill in
            return redirect('/');
        }
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'slot' => ['required', 'integer', 'between:1,16'], 'name' => ['required', 'string', 'max:100'], 'mobile' => ['required', 'string', 'max:20'], 'amount' => ['required', 'integer', 'min:1']]);
        $own = OpenPayments::tokens($request);
        try {
            $r = $online->start($data, (string) $request->ip(), $own);
        } catch (BookingException $e) {
            return back()->withErrors(['online' => $e->getMessage()])->withInput();
        }

        return redirect()->away($r['redirect_url'])->withCookie(OpenPayments::cookie(array_merge([$r['token']], $own)));
    }

    /** R77: "my slots": whatever this browser has open, so a customer who pressed Back and forgot which slot he chose can find it again. */
    public function mine(Request $request): Response
    {
        return response()->view('online.mine', ['open' => OpenPayments::list($request), 'live' => false])->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }

    /** R77: back to the payment page of a payment that is still open (the Continue button). The secret token in the link is the proof. */
    public function continue(string $token, OnlineBookingService $online): RedirectResponse
    {
        $c = $online->byToken($token);
        abort_if($c === null, 404);
        $url = $online->continueUrl($c);
        if ($url === null) {
            return redirect('/')->with('public_notice', 'That payment is not open any more. Please choose a slot again.');
        }

        return redirect()->away($url)->header('Cache-Control', 'no-store, private');
    }

    /** R77: the customer changed his mind: let the slot go at once. If the payment page is still open in another tab and he pays there, the late payment is handled as always (booked if the slot is still free, else paid back). */
    public function release(Request $request, string $token, OnlineBookingService $online): RedirectResponse
    {
        $c = $online->byToken($token);
        abort_if($c === null, 404);
        $wasOpen = $c->status === 'pending';
        $online->fail($c, 'cancelled');
        $rest = array_values(array_diff(OpenPayments::tokens($request), [$token]));

        return redirect('/')->with('public_notice', $wasOpen ? 'Cancelled. Nothing was charged and the slot is free again.' : 'That payment was already finished.')->withCookie(OpenPayments::cookie($rest));
    }

    /** The gateway sends the customer back here (success / fail / cancel). The page itself proves nothing: the server asks the gateway. */
    public function back(Request $request, string $token, string $outcome, OnlineBookingService $online): RedirectResponse
    {
        $c = $online->byToken($token);
        abort_if($c === null, 404);
        if ($outcome === 'success') {
            $online->finalize($c, $request->all());
        } else {
            $online->fail($c, $outcome === 'cancel' ? 'cancelled' : 'failed');
        }

        return redirect()->route('pay.result', $token);
    }

    /** bKash sends the browser back here. Only the word in ?status is read; a "success" still has to be confirmed by our server (execute + query). */
    public function bkashBack(Request $request, string $token, OnlineBookingService $online): RedirectResponse
    {
        $c = $online->byToken($token);
        abort_if($c === null, 404);
        match ((string) $request->query('status')) {
            'success' => $online->finalize($c, []),
            'cancel' => $online->fail($c, 'cancelled'),
            default => $online->fail($c, 'failed'),
        };

        return redirect()->route('pay.result', $token);
    }

    /** The gateway's own server-to-server message. Same rule: it only tells us where to look. */
    public function ipn(Request $request, OnlineBookingService $online): Response
    {
        $c = $online->byTranId((string) $request->input('tran_id'));
        if ($c !== null && in_array(strtoupper((string) $request->input('status')), ['VALID', 'VALIDATED'], true)) {
            $online->finalize($c, $request->all());
        }

        return response('ok', 200)->header('Content-Type', 'text/plain');
    }

    public function result(string $token, OnlineBookingService $online, Settings $settings): View|RedirectResponse
    {
        $c = $online->byToken($token);
        abort_if($c === null, 404);
        if ($c->status === 'paid') {
            return redirect()->route('ticket', $c->ticket_token);
        }

        return view('online.result', ['c' => $c, 'contact' => $this->contact($settings), 'live' => false]);
    }

    /** The customer's ticket: a long secret link nobody else has. */
    public function ticket(string $ticketToken, Settings $settings): View
    {
        $c = $this->paidByTicket($ticketToken);

        return view('online.ticket', ['c' => $c, 'contact' => $this->contact($settings), 'live' => false]);
    }

    public function ticketImage(string $ticketToken, BusinessClock $clock, Settings $settings): Response
    {
        $c = $this->paidByTicket($ticketToken);
        $b = DB::table('bookings')->where('id', $c->booking_id)->first();
        $l = $clock->slotLabels((int) $b->slot_no);
        $due = $b->status === 'voided' ? 0 : max(0, $b->total - ($b->paid_total - $b->refunded_total));
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $date = CarbonImmutable::parse(substr((string) $b->slot_date, 0, 10))->format('l, j F Y');
        $qr = Qr::dataUri(url('/v/'.$b->verify_token));
        $status = $b->status === 'voided' ? 'VOIDED' : ($due === 0 ? 'FULLY PAID' : 'BALANCE DUE');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="720" height="1000" viewBox="0 0 720 1000" font-family="Arial, Helvetica, sans-serif">'
            .'<rect width="720" height="1000" rx="36" fill="#0B1B13"/><rect x="18" y="18" width="684" height="964" rx="26" fill="#0F2A1B" stroke="#3BE07F" stroke-width="3"/>'
            .'<text x="360" y="92" text-anchor="middle" font-size="40" font-weight="800" fill="#C8FF2E" letter-spacing="3">KHULNA TURF</text>'
            .'<text x="360" y="130" text-anchor="middle" font-size="20" fill="#B7C9BE" letter-spacing="4">BOOKING TICKET</text>'
            .'<text x="360" y="230" text-anchor="middle" font-size="76" font-weight="800" fill="#FFFFFF">'.$e($l['start']).' – '.$e($l['end']).'</text>'
            .'<text x="360" y="285" text-anchor="middle" font-size="30" fill="#C8FF2E">'.$e($date).'</text>'
            .'<rect x="210" y="320" width="300" height="300" rx="18" fill="#FFFFFF"/><image x="222" y="332" width="276" height="276" xlink:href="'.$e($qr).'" href="'.$e($qr).'"/>'
            .'<text x="360" y="672" text-anchor="middle" font-size="46" font-weight="800" fill="#FFFFFF" letter-spacing="2">'.$e($b->code).'</text>'
            .'<text x="360" y="725" text-anchor="middle" font-size="30" fill="#F3F8F1">'.$e($b->customer_name_snapshot).'</text>'
            .'<text x="360" y="765" text-anchor="middle" font-size="26" fill="#B7C9BE">'.$e($b->customer_mobile_snapshot).'</text>'
            .'<line x1="60" y1="805" x2="660" y2="805" stroke="#2B5A3F" stroke-width="2"/>'
            .'<text x="60" y="855" font-size="26" fill="#B7C9BE">Total</text><text x="660" y="855" text-anchor="end" font-size="30" font-weight="700" fill="#FFFFFF">Tk '.number_format($b->total).'</text>'
            .'<text x="60" y="898" font-size="26" fill="#B7C9BE">Paid</text><text x="660" y="898" text-anchor="end" font-size="30" font-weight="700" fill="#FFFFFF">Tk '.number_format($b->paid_total).'</text>'
            .'<text x="60" y="941" font-size="26" fill="#B7C9BE">Due at the turf</text><text x="660" y="941" text-anchor="end" font-size="30" font-weight="700" fill="#'.($due === 0 ? '3BE07F' : 'FFB347').'">Tk '.number_format($due).'</text>'
            .'<text x="360" y="975" text-anchor="middle" font-size="20" font-weight="700" fill="#C8FF2E" letter-spacing="3">'.$e($status).'</text></svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    private function paidByTicket(string $ticketToken): object
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $ticketToken) === 1, 404);
        $c = DB::table('online_checkouts')->where('ticket_token', $ticketToken)->where('status', 'paid')->first();
        abort_if($c === null, 404);

        return $c;
    }

    // ---------------- the fake gateway (build / demo only) ----------------

    private function fakeAllowed(): void
    {
        abort_unless(PaymentSettings::driver() === 'fake' && (config('app.env') !== 'production' || config('payment.allow_fake_in_production')), 404);
    }

    public function fakePage(string $token, OnlineBookingService $online): View
    {
        $this->fakeAllowed();
        $c = $online->byToken($token);
        abort_if($c === null, 404);

        return view('online.fake', ['c' => $c]);
    }

    public function fakePress(string $token, string $outcome, OnlineBookingService $online): RedirectResponse
    {
        $this->fakeAllowed();
        $c = $online->byToken($token);
        abort_if($c === null || ! in_array($outcome, ['success', 'fail', 'cancel', 'wrong_amount'], true), 404);
        FakeGateway::press($c->tran_id, $outcome);
        $to = match ($outcome) {
            'success', 'wrong_amount' => 'pay.success', 'fail' => 'pay.fail', default => 'pay.cancel'
        };

        return redirect()->route($to, $token);
    }
}
