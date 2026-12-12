<?php

namespace App\Services\Sms;

use App\Models\Booking;
use App\Services\Booking\Money;
use App\Services\Settings;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;

/** The only two SMS a booking can ever get (docs/04 §5, 12 §5). English, plain ASCII (Tk, not ৳), at most 160 characters for the usual case. */
class SmsTexts
{
    public function __construct(private BusinessClock $clock, private Settings $settings) {}

    /** The Owner's Settings tick (R61): does the fully-paid SMS carry the live-watch link, ID and password? One setting for every booking. */
    private function withWatch(): bool
    {
        return (bool) $this->settings->get('sms_send_watch');
    }

    private function when(Booking $b): string
    {
        $d = CarbonImmutable::createFromFormat('Y-m-d', $b->slot_date->format('Y-m-d'), BusinessClock::TIMEZONE);
        $l = $this->clock->slotLabels($b->slot_no);

        return $d->format('j M').' '.$l['start'].'-'.$l['end'];
    }

    private function watchLink(): string
    {
        return rtrim((string) preg_replace('#^https?://#', '', (string) config('app.url')), '/').'/watch';
    }

    /** The public live page (no login). Sent when the ID and password are NOT sent, so the customer still has a link to watch (R67). */
    private function liveLink(): string
    {
        return rtrim((string) preg_replace('#^https?://#', '', (string) config('app.url')), '/').'/live';
    }

    /** @param array{watch_id:string,password:string}|null $watch  given when the booking is already fully paid */
    public function confirmed(Booking $b, ?array $watch = null): string
    {
        $brand = config('sms.brand');
        if ($watch !== null && ! $this->withWatch()) {
            return "{$brand} {$b->code} confirmed, fully paid. {$this->when($b)}. Watch live: {$this->liveLink()}";
        }
        if ($watch !== null) {
            return "{$brand} {$b->code} confirmed, fully paid. {$this->when($b)}. Watch live: {$this->watchLink()} ID {$watch['watch_id']} Pass {$watch['password']}";
        }

        return "{$brand}: {$b->code} confirmed. {$this->when($b)}. Paid ".Money::tk($b->paid_total).'. Due '.Money::tk($b->due).'. Thank you.';
    }

    /** @param array{watch_id:string,password:string} $watch */
    public function fullyPaid(Booking $b, array $watch): string
    {
        $brand = config('sms.brand');
        if (! $this->withWatch()) {
            return "{$brand} {$b->code} fully paid. {$this->when($b)}. Watch live: {$this->liveLink()}";
        }

        return "{$brand} {$b->code} fully paid. Watch live {$this->when($b)} at {$this->watchLink()} ID {$watch['watch_id']} Pass {$watch['password']}";
    }
}
