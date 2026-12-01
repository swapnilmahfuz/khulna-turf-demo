<?php

namespace App\Services\Public;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Services\Settings;
use App\Services\Streaming\DeviceService;
use App\Services\Streaming\WatchViewer;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

/**
 * Public Live (R13, R24): the video is shown only when the feed is on air AND the Owner allowed public viewing.
 * Otherwise "Not live right now" and the stream link is never sent to the public.
 * Without a YouTube connection it stays simple (the Owner pastes a link and flips two switches); with one (Phase 6b) the public sees only the running public broadcast of a slot nobody booked (R35).
 */
class LiveService
{
    public function __construct(private Audit $audit, private PermissionService $permissions, private Settings $settings, private DeviceService $devices) {}

    /** YouTube watch / live / youtu.be / embed link or a bare 11-character id -> privacy-friendly embed address. */
    public static function embedFrom(string $input): ?string
    {
        $t = trim($input);
        if ($t === '') {
            return null;
        }
        $id = null;
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $t)) {
            $id = $t;
        } elseif (preg_match('#^https://(?:www\.|m\.)?(?:youtube\.com|youtube-nocookie\.com)/(?:watch\?(?:[^\#]*&)?v=|live/|embed/|shorts/)([A-Za-z0-9_-]{11})(?:[&?/\#]|$)#', $t, $m)) {
            $id = $m[1];
        } elseif (preg_match('#^https://youtu\.be/([A-Za-z0-9_-]{11})(?:[?/\#]|$)#', $t, $m)) {
            $id = $m[1];
        }

        return $id === null ? null : "https://www.youtube-nocookie.com/embed/{$id}?rel=0&modestbranding=1";
    }

    public function settings(): object
    {
        return DB::table('streaming_settings')->where('turf_id', Turf::main()->id)->first();
    }

    /** @return array{live:bool,embed:?string} the embed address is only given when the public may see it */
    public function publicState(): array
    {
        $s = $this->settings();
        if (DB::table('youtube_connections')->where('turf_id', Turf::main()->id)->exists()) {
            // YouTube is connected (Phase 6b): only a running PUBLIC broadcast of a slot nobody booked can be shown
            $b = $s === null || ! $s->camera_live || ! $s->public_live_enabled ? null : DB::table('stream_broadcasts')
                ->where('type', 'public')->where('state', 'live')->where('closes_at', '>', app(BusinessClock::class)->now()->format('Y-m-d H:i:s'))
                ->whereNotNull('youtube_broadcast_id')->orderByDesc('id')->first();
            $embed = $b === null ? null : WatchViewer::embed($b->youtube_broadcast_id);

            return ['live' => $embed !== null, 'embed' => $embed];
        }
        $embed = self::embedFrom((string) $this->settings->get('public_stream_url', ''));
        $live = $s !== null && $s->camera_live && $s->public_live_enabled && $embed !== null;

        return ['live' => $live, 'embed' => $live ? $embed : null];
    }

    public function setCameraLive(User $user, bool $on): void
    {
        abort_unless($this->permissions->can($user, 'streaming.manage'), 403);
        if ($this->flag($user, 'camera_live', $on, 'live.camera')) {
            $this->devices->enqueueForAll($on ? 'start_feed' : 'stop_feed', $user);
        }
    }

    public function setPublicLive(User $user, bool $on): void
    {
        abort_unless($this->permissions->can($user, 'live.public_toggle'), 403);
        $this->flag($user, 'public_live_enabled', $on, 'live.public');
    }

    public function setStreamUrl(User $user, string $input): void
    {
        abort_unless($this->permissions->can($user, 'streaming.manage'), 403);
        if (trim($input) !== '' && self::embedFrom($input) === null) {
            throw BookingException::invalid('Paste a YouTube link (watch, live or youtu.be) or the 11-character video id.');
        }
        $this->settings->set('public_stream_url', trim($input), $user);
    }

    private function flag(User $user, string $column, bool $on, string $action): bool
    {
        return DB::transaction(function () use ($user, $column, $on, $action) {
            $row = DB::table('streaming_settings')->where('turf_id', Turf::main()->id)->lockForUpdate()->first();
            if ((bool) $row->{$column} === $on) {
                return false;
            }
            DB::table('streaming_settings')->where('id', $row->id)->update([$column => $on, 'updated_by' => $user->id, 'updated_at' => now()]);
            $this->audit->record($action, ['streaming_settings', $row->id], [$column => (bool) $row->{$column}], [$column => $on], $user);

            return true;
        }, 3);
    }
}
