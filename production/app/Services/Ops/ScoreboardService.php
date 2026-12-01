<?php

namespace App\Services\Ops;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The scoreboard (F11). One current match per turf. The timer is worked out from SERVER timestamps
 * (elapsed = saved seconds + now - started), so a TV that polls every 2 seconds never drifts.
 */
class ScoreboardService
{
    public const ACTIONS = ['score_a_inc', 'score_a_dec', 'score_b_inc', 'score_b_dec', 'start', 'pause', 'resume', 'reset', 'reset_all'];

    public function __construct(private BusinessClock $clock, private Audit $audit, private PermissionService $permissions) {}

    /** The current session (created the first time it is needed; its TV link stays the same for ever). */
    public function current(): object
    {
        $turf = Turf::main()->id;
        $row = DB::table('scoreboard_sessions')->where(['turf_id' => $turf, 'is_current' => true])->orderBy('id')->first();
        if ($row === null) {
            // serialise on the turf row so parallel first visits make ONE session
            DB::transaction(function () use ($turf) {
                DB::table('turfs')->where('id', $turf)->lockForUpdate()->first();
                if (! DB::table('scoreboard_sessions')->where(['turf_id' => $turf, 'is_current' => true])->exists()) {
                    DB::table('scoreboard_sessions')->insert(['turf_id' => $turf, 'team_a' => 'Team A', 'team_b' => 'Team B', 'display_token' => Str::random(32), 'is_current' => true, 'created_at' => now(), 'updated_at' => now()]);
                }
            }, 3);
            $row = DB::table('scoreboard_sessions')->where(['turf_id' => $turf, 'is_current' => true])->orderBy('id')->first();
        }

        return $row;
    }

    /** @return array<string,mixed> */
    public function state(?object $row = null): array
    {
        $r = $row ?? $this->current();
        $now = $this->clock->now();
        $elapsed = (int) $r->elapsed_seconds;
        if ($r->timer_status === 'running' && $r->timer_started_at !== null) {
            $elapsed += max(0, (int) $now->diffInSeconds(Carbon::parse($r->timer_started_at, BusinessClock::TIMEZONE), true));
        }

        return ['team_a' => $r->team_a, 'team_b' => $r->team_b, 'score_a' => (int) $r->score_a, 'score_b' => (int) $r->score_b, 'status' => $r->timer_status, 'elapsed' => $elapsed, 'server_now' => $now->format('Y-m-d H:i:s'), 'server_ts' => $now->getTimestamp()];
    }

    public function byToken(string $token): ?array
    {
        $row = DB::table('scoreboard_sessions')->where('display_token', $token)->first();

        return $row === null ? null : $this->state($row);
    }

    public function act(User $user, string $action, ?string $teamA = null, ?string $teamB = null): array
    {
        abort_unless($this->permissions->can($user, 'scoreboard.control'), 403);
        if ($teamA !== null || $teamB !== null) {
            return $this->setTeams($user, (string) $teamA, (string) $teamB);
        }
        if (! in_array($action, self::ACTIONS, true)) {
            throw BookingException::invalid('Unknown scoreboard action.');
        }
        $cur = $this->current();

        return DB::transaction(function () use ($user, $action, $cur) {
            $r = DB::table('scoreboard_sessions')->where('id', $cur->id)->lockForUpdate()->first();
            $now = $this->clock->now()->format('Y-m-d H:i:s');
            $u = ['updated_by' => $user->id, 'updated_at' => now()];
            $elapsed = $this->state($r)['elapsed'];
            switch ($action) {
                case 'score_a_inc': $u['score_a'] = min(99, $r->score_a + 1);
                    break;
                case 'score_a_dec': $u['score_a'] = max(0, $r->score_a - 1);
                    break;
                case 'score_b_inc': $u['score_b'] = min(99, $r->score_b + 1);
                    break;
                case 'score_b_dec': $u['score_b'] = max(0, $r->score_b - 1);
                    break;
                case 'start':
                case 'resume':
                    if ($r->timer_status !== 'running') {
                        $u += ['timer_status' => 'running', 'timer_started_at' => $now];
                    }
                    break;
                case 'pause':
                    if ($r->timer_status === 'running') {
                        $u += ['timer_status' => 'paused', 'elapsed_seconds' => $elapsed, 'timer_started_at' => null];
                    }
                    break;
                case 'reset':
                    $u += ['timer_status' => 'stopped', 'elapsed_seconds' => 0, 'timer_started_at' => null];
                    break;
                case 'reset_all':
                    $u += ['timer_status' => 'stopped', 'elapsed_seconds' => 0, 'timer_started_at' => null, 'score_a' => 0, 'score_b' => 0];
                    break;
            }
            DB::table('scoreboard_sessions')->where('id', $r->id)->update($u);
            $this->audit->record('scoreboard.'.$action, ['scoreboard_session', $r->id], null, null, $user);

            return $this->state(DB::table('scoreboard_sessions')->find($r->id));
        }, 3);
    }

    private function setTeams(User $user, string $a, string $b): array
    {
        $a = trim($a);
        $b = trim($b);
        if ($a === '' || $b === '' || mb_strlen($a) > 60 || mb_strlen($b) > 60) {
            throw BookingException::invalid('Enter both team names (up to 60 characters each).');
        }
        $cur = $this->current();
        DB::table('scoreboard_sessions')->where('id', $cur->id)->update(['team_a' => $a, 'team_b' => $b, 'updated_by' => $user->id, 'updated_at' => now()]);
        $this->audit->record('scoreboard.teams', ['scoreboard_session', $cur->id], ['a' => $cur->team_a, 'b' => $cur->team_b], ['a' => $a, 'b' => $b], $user);

        return $this->state(DB::table('scoreboard_sessions')->find($cur->id));
    }
}
