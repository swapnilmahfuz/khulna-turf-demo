<?php

namespace App\Services\Streaming;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

/** The Turf Stream Box as the server sees it (docs/12 §3.1): a device token, a command queue and a heartbeat. */
class DeviceService
{
    public function __construct(private Audit $audit, private PermissionService $permissions, private BusinessClock $clock) {}

    /** @return array{id:int,token:string} the token is shown ONCE; only its SHA-256 is stored */
    public function create(User $user, string $name): array
    {
        abort_unless($this->permissions->can($user, 'streaming.manage'), 403);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw BookingException::invalid('Give the Stream Box a name (up to 80 characters).');
        }
        $token = 'sb_'.bin2hex(random_bytes(24));
        $id = DB::table('stream_devices')->insertGetId(['turf_id' => Turf::main()->id, 'name' => $name, 'token_hash' => hash('sha256', $token), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit->record('stream_device.create', ['stream_devices', $id], null, ['name' => $name], $user);

        return ['id' => $id, 'token' => $token];
    }

    /** A new token; the old one stops working at once. */
    public function rotate(User $user, int $id): string
    {
        abort_unless($this->permissions->can($user, 'streaming.manage'), 403);
        $token = 'sb_'.bin2hex(random_bytes(24));
        $n = DB::table('stream_devices')->where('id', $id)->update(['token_hash' => hash('sha256', $token), 'is_active' => true, 'updated_at' => now()]);
        abort_if($n === 0, 404);
        $this->audit->record('stream_device.rotate', ['stream_devices', $id], null, null, $user);

        return $token;
    }

    public function deactivate(User $user, int $id): void
    {
        abort_unless($this->permissions->can($user, 'streaming.manage'), 403);
        $n = DB::table('stream_devices')->where('id', $id)->update(['is_active' => false, 'updated_at' => now()]);
        abort_if($n === 0, 404);
        $this->audit->record('stream_device.deactivate', ['stream_devices', $id], null, null, $user);
    }

    public function authenticate(?string $token): ?object
    {
        if ($token === null || $token === '' || strlen($token) > 200) {
            return null;
        }

        return DB::table('stream_devices')->where('token_hash', hash('sha256', $token))->where('is_active', true)->first();
    }

    /** Pending commands, marked delivered (acked) in the same step. Oldest first. */
    public function takeCommands(int $deviceId): array
    {
        return DB::transaction(function () use ($deviceId) {
            $rows = DB::table('stream_device_commands')->where('device_id', $deviceId)->where('status', 'pending')->orderBy('id')->lockForUpdate()->get();
            if ($rows->isNotEmpty()) {
                DB::table('stream_device_commands')->whereIn('id', $rows->pluck('id'))->update(['status' => 'acked', 'acked_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
            }

            return $rows->map(fn ($r) => ['id' => (int) $r->id, 'command' => $r->command])->all();
        }, 3);
    }

    /** Stores the box's report. Only known fields, trimmed; nothing secret can be kept here. */
    public function heartbeat(int $deviceId, array $in): void
    {
        $status = [];
        foreach (['feed_running' => 'bool', 'state' => 'str', 'bitrate_kbps' => 'num', 'speed' => 'num', 'frame' => 'num', 'restarts' => 'num', 'uptime_s' => 'num', 'mode' => 'str', 'degraded' => 'bool', 'last_error' => 'str', 'plan' => 'str', 'agent_version' => 'str', 'desired' => 'str'] as $k => $type) {
            if (! array_key_exists($k, $in) || $in[$k] === null) {
                continue;
            }
            $v = $in[$k];
            $status[$k] = match ($type) {
                'bool' => (bool) $v,
                'num' => is_numeric($v) ? $v + 0 : null,
                default => is_scalar($v) ? mb_substr((string) $v, 0, 200) : null,
            };
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        DB::table('stream_devices')->where('id', $deviceId)->update(['last_seen_at' => $now, 'status' => json_encode($status), 'updated_at' => now()]);
        // an acknowledged command is "done" once the box's real state matches it
        if (array_key_exists('feed_running', $status)) {
            $done = $status['feed_running'] ? 'start_feed' : 'stop_feed';
            DB::table('stream_device_commands')->where('device_id', $deviceId)->where('status', 'acked')->where('command', $done)->update(['status' => 'done', 'updated_at' => now()]);
        }
    }

    /** Tell every active box what the camera switch now says. Older unread commands are replaced. */
    public function enqueueForAll(string $command, ?User $by): void
    {
        foreach (DB::table('stream_devices')->where('is_active', true)->pluck('id') as $id) {
            DB::table('stream_device_commands')->where('device_id', $id)->where('status', 'pending')->update(['status' => 'failed', 'updated_at' => now()]);
            DB::table('stream_device_commands')->insert(['device_id' => $id, 'command' => $command, 'status' => 'pending', 'created_by' => $by?->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function list(): array
    {
        $limit = $this->clock->now()->subSeconds((int) config('streaming.device_offline_after'))->format('Y-m-d H:i:s');

        return DB::table('stream_devices')->where('turf_id', Turf::main()->id)->orderBy('id')->get()->map(fn ($d) => [
            'id' => (int) $d->id, 'name' => $d->name, 'active' => (bool) $d->is_active, 'last_seen_at' => $d->last_seen_at,
            'online' => $d->is_active && $d->last_seen_at !== null && $d->last_seen_at >= $limit, 'status' => json_decode((string) $d->status, true) ?: [],
        ])->all();
    }
}
