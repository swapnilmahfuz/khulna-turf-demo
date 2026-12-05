<?php

namespace App\Services\Streaming;

use App\Support\BusinessClock;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A booked customer's Watch ID + password login and what they may see (docs/12 §4). Never a name, mobile or amount.
 * A viewer can only ever receive the embed of the broadcast made for THEIR booking.
 */
class WatchViewer
{
    public function __construct(private BusinessClock $clock) {}

    private function key(string $watchId, string $ip): string
    {
        return 'watch-login:'.sha1(strtoupper($watchId).'|'.$ip);
    }

    /** @return array{ok:bool,credential_id?:int,locked_minutes?:int} */
    public function attempt(string $watchId, string $password, string $ip, string $agent): array
    {
        $key = $this->key($watchId, $ip);
        $max = (int) config('streaming.watch_max_tries');
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return ['ok' => false, 'locked_minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))];
        }
        $row = DB::table('watch_credentials')->where('watch_id', strtoupper(trim($watchId)))->first();
        $plain = $row !== null ? Crypt::decryptString($row->password_encrypted) : str_repeat('x', 6);
        $good = hash_equals($plain, trim($password)) && $row !== null && $row->revoked_at === null
            && DB::table('bookings')->where('id', $row->booking_id)->value('status') === 'confirmed';
        DB::table('watch_logins')->insert(['watch_credential_id' => $row?->id, 'ip' => mb_substr($ip, 0, 45), 'user_agent' => mb_substr($agent, 0, 255), 'success' => $good]);
        if (! $good) {
            RateLimiter::hit($key, (int) config('streaming.watch_lock_seconds'));

            return ['ok' => false];
        }
        RateLimiter::clear($key);

        return ['ok' => true, 'credential_id' => (int) $row->id];
    }

    /**
     * @return array{state:string,message:string,embed?:string,starts_at?:string}
     *                                                                            state: invalid | waiting | starting | live | ended
     */
    public function status(int $credentialId): array
    {
        $c = DB::table('watch_credentials')->where('id', $credentialId)->first();
        $b = $c === null ? null : DB::table('bookings')->where('id', $c->booking_id)->first();
        if ($c === null || $c->revoked_at !== null || $b === null || $b->status !== 'confirmed') {
            return ['state' => 'invalid', 'message' => 'This watch login is no longer valid. Please ask the turf.'];
        }
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');
        $date = $b->slot_date;
        $start = $this->clock->slotStart($date, (int) $b->slot_no);
        $end = $this->clock->slotEnd($date, (int) $b->slot_no);
        if ($nowStr < $c->valid_from) {
            return ['state' => 'waiting', 'message' => 'Your session starts at '.$start->format('g:i a').' on '.$start->format('j M').'.', 'starts_at' => $start->format('g:i a')];
        }
        if ($nowStr >= $end->format('Y-m-d H:i:s') || $nowStr > $c->valid_until) {
            return ['state' => 'ended', 'message' => 'Your session has ended. Thank you for playing at Khulna Turf.'];
        }
        $live = DB::table('stream_broadcasts')->where('type', 'booking')->where('booking_id', $b->id)->where('state', 'live')->where('closes_at', '>', $nowStr)->whereNotNull('youtube_broadcast_id')->orderByDesc('id')->first();
        if ($live === null) {
            return ['state' => 'starting', 'message' => $nowStr < $start->format('Y-m-d H:i:s') ? 'Your session starts at '.$start->format('g:i a').'. The video opens then.' : 'Getting the video ready. This page will update by itself.'];
        }

        return ['state' => 'live', 'message' => 'You are watching live.', 'embed' => self::embed($live->youtube_broadcast_id)];
    }

    public static function embed(string $videoId): string
    {
        return 'https://www.youtube-nocookie.com/embed/'.rawurlencode($videoId).'?autoplay=1&rel=0&modestbranding=1';
    }
}
