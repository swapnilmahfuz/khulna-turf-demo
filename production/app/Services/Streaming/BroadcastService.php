<?php

namespace App\Services\Streaming;

use App\Models\Turf;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Drives the YouTube broadcasts once a minute (docs/12 §3.2, R35).
 * One persistent stream carries ONE broadcast at a time, so each slot gets one broadcast: at the slot start it is created
 * (Unlisted), bound and put live; at the slot end it is ended and made Private. A slot with a booking gets a "booking"
 * broadcast (only that customer's watch login shows it). A free slot gets a "public" broadcast only when the Owner allowed public live.
 * Failures are kept in last_error and retried every minute until the slot ends; the Owner sees them on Live control.
 */
class BroadcastService
{
    public function __construct(private StreamProvider $provider, private BusinessClock $clock) {}

    /** @return array{ended:int,started:int,failed:int} */
    public function tick(): array
    {
        $turfId = Turf::main()->id;
        $conn = DB::table('youtube_connections')->where('turf_id', $turfId)->first();
        $out = ['ended' => 0, 'started' => 0, 'failed' => 0];
        if ($conn === null) {
            return $out;
        }
        $refresh = Crypt::decryptString($conn->refresh_token);

        // one tick at a time: the streaming_settings row is the lock (cron's withoutOverlapping is the first line)
        DB::transaction(function () use ($turfId, $conn, $refresh, &$out) {
            $s = DB::table('streaming_settings')->where('turf_id', $turfId)->lockForUpdate()->first();
            $now = $this->clock->now();
            $nowStr = $now->format('Y-m-d H:i:s');
            $date = $this->clock->today($now);
            $slot = $this->clock->slotNumberAt($now);

            // 1. close what must close
            $open = DB::table('stream_broadcasts')->where('turf_id', $turfId)->whereIn('state', ['created', 'live', 'failed'])->orderBy('id')->get();
            foreach ($open as $b) {
                $mustEnd = $b->closes_at <= $nowStr
                    || ($b->type === 'booking' && DB::table('bookings')->where('id', $b->booking_id)->value('status') !== 'confirmed')
                    || ($b->type === 'public' && (! $s->public_live_enabled || $this->bookingFor($turfId, $b->slot_date, (int) $b->slot_no) !== null));
                if (! $mustEnd) {
                    continue;
                }
                if ($b->youtube_broadcast_id === null) {
                    DB::table('stream_broadcasts')->where('id', $b->id)->update(['state' => 'ended', 'updated_at' => now()]);

                    continue;
                }
                try {
                    $this->provider->end($refresh, $b->youtube_broadcast_id);
                    DB::table('stream_broadcasts')->where('id', $b->id)->update(['state' => 'ended', 'privacy' => 'private', 'last_error' => null, 'updated_at' => now()]);
                    $out['ended']++;
                } catch (\Throwable $e) {
                    $this->fail($b->id, $e);
                    $out['failed']++;
                }
            }

            // 2. the current slot
            if (! $s->camera_live) {
                return;
            }
            $active = DB::table('stream_broadcasts')->where('turf_id', $turfId)->where('slot_date', $date)->where('slot_no', $slot)->whereIn('state', ['created', 'live', 'failed'])->first();
            if ($active === null) {
                $bookingId = $this->bookingFor($turfId, $date, $slot);
                $type = $bookingId !== null ? 'booking' : ($s->public_live_enabled ? 'public' : null);
                if ($type !== null) {
                    DB::table('stream_broadcasts')->insert([
                        'turf_id' => $turfId, 'type' => $type, 'booking_id' => $bookingId, 'slot_date' => $date, 'slot_no' => $slot, 'privacy' => 'unlisted', 'state' => 'created',
                        'opens_at' => $this->clock->slotStart($date, $slot)->format('Y-m-d H:i:s'), 'closes_at' => $this->clock->slotEnd($date, $slot)->format('Y-m-d H:i:s'),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $active = DB::table('stream_broadcasts')->where('turf_id', $turfId)->where('slot_date', $date)->where('slot_no', $slot)->orderByDesc('id')->first();
                }
            }
            if ($active !== null && $active->state !== 'live') {
                $this->advance($active, $refresh, $conn->stream_id, $out);
            }
        }, 1);

        return $out;
    }

    private function advance(object $b, string $refresh, string $streamId, array &$out): void
    {
        try {
            $id = $b->youtube_broadcast_id;
            if ($id === null) {
                $id = $this->provider->createBroadcast($refresh, 'Khulna Turf '.$b->slot_date.' '.$this->clock->slotLabels((int) $b->slot_no)['start'], $this->clock->slotStart($b->slot_date, (int) $b->slot_no)->utc()->format('Y-m-d\TH:i:s\Z'), $streamId);
                DB::table('stream_broadcasts')->where('id', $b->id)->update(['youtube_broadcast_id' => $id, 'updated_at' => now()]);
            }
            $this->provider->goLive($refresh, $id);
            DB::table('stream_broadcasts')->where('id', $b->id)->update(['state' => 'live', 'last_error' => null, 'updated_at' => now()]);
            $out['started']++;
        } catch (\Throwable $e) {
            $this->fail($b->id, $e);
            $out['failed']++;
        }
    }

    private function fail(int $id, \Throwable $e): void
    {
        DB::table('stream_broadcasts')->where('id', $id)->whereIn('state', ['created', 'live', 'failed'])->update(['state' => DB::raw("CASE WHEN state = 'live' THEN 'live' ELSE 'failed' END"), 'last_error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
    }

    private function bookingFor(int $turfId, string $date, int $slot): ?int
    {
        $id = DB::table('bookings')->where('turf_id', $turfId)->where('slot_date', $date)->where('slot_no', $slot)->where('status', 'confirmed')->value('id');

        return $id === null ? null : (int) $id;
    }
}
