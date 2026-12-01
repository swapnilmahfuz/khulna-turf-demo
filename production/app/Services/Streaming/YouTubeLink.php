<?php

namespace App\Services\Streaming;

use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** The Owner's one-time "Connect YouTube". The refresh token is stored encrypted and never shown. */
class YouTubeLink
{
    public function __construct(private StreamProvider $provider, private Audit $audit, private PermissionService $permissions) {}

    public function configured(): bool
    {
        return $this->provider->configured();
    }

    public function connection(): ?object
    {
        return DB::table('youtube_connections')->where('turf_id', Turf::main()->id)->first();
    }

    public function authUrl(User $user, string $state, string $redirect): string
    {
        abort_unless($this->permissions->can($user, 'streaming.manage'), 403);

        return $this->provider->authUrl($state, $redirect);
    }

    /** @throws \RuntimeException with a plain message when Google refuses */
    public function complete(User $user, string $code, string $redirect): void
    {
        abort_unless($this->permissions->can($user, 'streaming.manage'), 403);
        $info = $this->provider->exchangeCode($code, $redirect);
        $existing = $this->connection();
        $stream = $this->provider->ensureStream($info['refresh_token'], $existing?->channel_id === $info['channel_id'] ? $existing->stream_id : null);
        $row = ['channel_id' => $info['channel_id'], 'channel_title' => $info['channel_title'], 'refresh_token' => Crypt::encryptString($info['refresh_token']), 'stream_id' => $stream, 'connected_by' => $user->id, 'updated_at' => now()];
        if ($existing === null) {
            $id = DB::table('youtube_connections')->insertGetId($row + ['turf_id' => Turf::main()->id, 'created_at' => now()]);
        } else {
            DB::table('youtube_connections')->where('id', $existing->id)->update($row);
            $id = $existing->id;
        }
        $this->audit->record('youtube.connect', ['youtube_connections', $id], null, ['channel' => $info['channel_title']], $user);
    }
}
