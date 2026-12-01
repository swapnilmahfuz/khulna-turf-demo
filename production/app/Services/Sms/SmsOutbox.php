<?php

namespace App\Services\Sms;

use App\Models\Booking;
use App\Models\User;
use App\Services\Audit;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SMS outbox (docs/04 §5). Rows are added INSIDE the booking transaction; they are sent after commit and by the scheduler.
 * The UNIQUE event_key (booking.confirmed:{id}, booking.fully_paid:{id}) is what limits a booking to two SMS.
 * A row that is `sent` is never sent again.
 */
class SmsOutbox
{
    public function __construct(private SmsGateway $gateway, private BusinessClock $clock, private Audit $audit) {}

    /** Queue an event. Returns false (and adds nothing) when that event already exists. Call inside the transaction. */
    public function queue(string $eventKey, Booking $booking, string $text): bool
    {
        $exists = DB::table('sms_outbox')->where('event_key', $eventKey)->exists();
        if ($exists) {
            return false;
        }
        DB::table('sms_outbox')->insert([
            'event_key' => $eventKey, 'booking_id' => $booking->id, 'to_mobile' => $booking->customer_mobile_snapshot, 'body' => $text,
            'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => $this->clock->now()->format('Y-m-d H:i:s'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return true;
    }

    /** Claim and send everything that is due. Safe to run from several processes at once. Returns how many were sent. */
    public function process(int $limit = 50): int
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $ids = DB::table('sms_outbox')
            ->where(function ($q) use ($now) {
                $q->whereIn('status', ['pending', 'retry'])->where(fn ($w) => $w->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now));
            })
            ->orWhere(fn ($q) => $q->where('status', 'sending')->where('locked_until', '<', $now))   // a sender that died
            ->orderBy('id')->limit($limit)->pluck('id');
        $sent = 0;
        foreach ($ids as $id) {
            $sent += $this->attempt((int) $id) ? 1 : 0;
        }

        return $sent;
    }

    /** Try to send one row. Only one process can claim it. */
    public function attempt(int $id): bool
    {
        $now = $this->clock->now();
        $claimed = DB::table('sms_outbox')->where('id', $id)
            ->where(function ($q) use ($now) {
                $q->whereIn('status', ['pending', 'retry'])
                    ->orWhere(fn ($w) => $w->where('status', 'sending')->where('locked_until', '<', $now->format('Y-m-d H:i:s')));
            })
            ->update(['status' => 'sending', 'locked_until' => $now->addMinutes(2)->format('Y-m-d H:i:s'), 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if ($claimed !== 1) {
            return false;
        }
        $row = DB::table('sms_outbox')->where('id', $id)->first();
        try {
            $messageId = $this->gateway->send($row->to_mobile, $row->body);
            DB::table('sms_outbox')->where('id', $id)->update(['status' => 'sent', 'provider' => $this->gateway->name(), 'provider_message_id' => $messageId, 'sent_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'locked_until' => null, 'last_error' => null, 'updated_at' => now()]);

            return true;
        } catch (Throwable $e) {
            $max = (int) config('sms.max_attempts');
            $backoff = config('sms.backoff_minutes');
            if ($row->attempts >= $max) {
                DB::table('sms_outbox')->where('id', $id)->update(['status' => 'failed', 'locked_until' => null, 'last_error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
            } else {
                $wait = $backoff[min($row->attempts, count($backoff)) - 1] ?? end($backoff);
                DB::table('sms_outbox')->where('id', $id)->update(['status' => 'retry', 'next_attempt_at' => $this->clock->now()->addMinutes($wait)->format('Y-m-d H:i:s'), 'locked_until' => null, 'last_error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
            }

            return false;
        }
    }

    /** Owner presses "Retry same SMS" on a failed row (O10): same row, same event, never a second successful send. */
    public function retryFailed(User $owner, int $id): bool
    {
        abort_unless($owner->role === 'owner', 403);
        $n = DB::table('sms_outbox')->where('id', $id)->where('status', 'failed')
            ->update(['status' => 'retry', 'attempts' => 0, 'next_attempt_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
        if ($n === 1) {
            $this->audit->record('sms.retry', ['sms_outbox', $id], null, null, $owner);
        }

        return $n === 1;
    }

    /** A void must not leave a "confirmed" SMS waiting to be sent. Call inside the void transaction. */
    public function cancelUnsent(int $bookingId): void
    {
        DB::table('sms_outbox')->where('booking_id', $bookingId)->whereIn('status', ['pending', 'retry', 'sending'])
            ->update(['status' => 'failed', 'last_error' => 'The booking was voided before this SMS was sent.', 'locked_until' => null, 'updated_at' => now()]);
    }
}
