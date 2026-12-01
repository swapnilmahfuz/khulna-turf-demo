<?php

namespace App\Services\Booking;

use App\Exceptions\BookingException;
use App\Models\SlotHold;
use App\Models\Turf;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\Settings;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Exclusive hold on one slot (docs/04 §4.1). The lock is the PRIMARY KEY of slot_occupancies:
 * whoever inserts the row first owns the slot; everybody else gets SLOT_TAKEN. Expiry is decided by server time.
 */
class HoldService
{
    public function __construct(private BusinessClock $clock, private Settings $settings, private PermissionService $permissions) {}

    /**
     * @return array{hold_id:int,token:string,expires_at:string,server_now:string,slot_date:string,slot_no:int}
     */
    public function create(User $user, string $date, int $slot): array
    {
        $this->assertAllowed($user, $date, $slot);
        $turf = Turf::main();

        return $this->retrying(fn () => DB::transaction(function () use ($user, $date, $slot, $turf) {
            $now = $this->clock->now();
            // one hold per user: release the previous one first (its occupancy row too)
            // (a plain read first: a locking read on a row that does not exist takes a gap lock and makes parallel holds deadlock)
            $prevId = DB::table('slot_holds')->where('user_id', $user->id)->value('id');
            if ($prevId !== null) {
                $prev = SlotHold::query()->whereKey($prevId)->lockForUpdate()->first();
                if ($prev !== null) {
                    DB::table('slot_occupancies')->where('slot_hold_id', $prev->id)->delete();
                    $prev->delete();
                }
            }

            $expires = $now->addMinutes((int) $this->settings->get('hold_minutes'))->format('Y-m-d H:i:s');
            $pk = ['turf_id' => $turf->id, 'slot_date' => $date, 'slot_no' => $slot];
            $hold = SlotHold::create($pk + ['user_id' => $user->id, 'expires_at' => $expires, 'token' => (string) Str::uuid()]);

            $this->place($pk, $hold->id, $expires, $now);

            return ['hold_id' => $hold->id, 'token' => $hold->token, 'expires_at' => $expires, 'server_now' => $now->format('Y-m-d H:i:s'), 'slot_date' => $date, 'slot_no' => $slot];
        }));
    }

    /** Put the hold on the slot: the primary key of slot_occupancies decides who owns it. An expired hold is taken over. */
    private function place(array $pk, int $holdId, string $expires, CarbonImmutable $now): void
    {
        $placed = false;
        for ($try = 0; $try < 3 && ! $placed; $try++) {
            try {
                DB::table('slot_occupancies')->insert($pk + ['kind' => 'hold', 'slot_hold_id' => $holdId, 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
                $placed = true;
            } catch (QueryException $e) {
                if (! $this->isDuplicate($e)) {
                    throw $e;
                }
                // somebody owns the row: lock it and see whether it is only an expired hold
                $existing = DB::table('slot_occupancies')->where($pk)->lockForUpdate()->first();
                if ($existing === null) {
                    continue;   // it vanished meanwhile: try the insert again
                }
                if ($existing->kind === 'hold' && $existing->expires_at <= $now->format('Y-m-d H:i:s')) {
                    DB::table('slot_occupancies')->where($pk)->delete();
                    DB::table('slot_holds')->where('id', $existing->slot_hold_id)->delete();

                    continue;
                }
                throw BookingException::slotTaken();
            }
        }
        if (! $placed) {
            throw BookingException::slotTaken();
        }
    }

    /**
     * The hold of an online payment in progress (R37): no user, a few minutes, same primary-key lock as every other hold.
     *
     * @return array{hold_id:int,expires_at:string}
     */
    public function createForOnline(string $date, int $slot, int $minutes): array
    {
        if ($this->clock->isEnded($date, $slot)) {
            throw BookingException::pastSlot();
        }
        $turf = Turf::main();

        return $this->retrying(fn () => DB::transaction(function () use ($date, $slot, $turf, $minutes) {
            $now = $this->clock->now();
            $expires = $now->addMinutes($minutes)->format('Y-m-d H:i:s');
            $pk = ['turf_id' => $turf->id, 'slot_date' => $date, 'slot_no' => $slot];
            $hold = SlotHold::create($pk + ['user_id' => null, 'expires_at' => $expires, 'token' => (string) Str::uuid()]);
            $this->place($pk, $hold->id, $expires, $now);

            return ['hold_id' => $hold->id, 'expires_at' => $expires];
        }));
    }

    /** Let go of an online hold (payment failed or cancelled), but only if it is still that hold. */
    public function releaseOnline(int $holdId): void
    {
        DB::transaction(function () use ($holdId) {
            $hold = SlotHold::query()->where('id', $holdId)->whereNull('user_id')->lockForUpdate()->first();
            if ($hold === null) {
                return;
            }
            DB::table('slot_occupancies')->where('slot_hold_id', $hold->id)->delete();
            $hold->delete();
        }, 3);
    }

    /**
     * Parallel requests can make the database pick a deadlock victim, or collide on the one-hold-per-user key.
     * Neither is a business refusal: the whole transaction is simply run again (it then sees what the winner did).
     */
    private function retrying(callable $work): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $work();
            } catch (QueryException $e) {
                $code = $e->errorInfo[1] ?? 0;
                $retryable = in_array($code, [1213, 1205], true) || ($code === 1062 && str_contains($e->getMessage(), 'slot_holds_user_id'));
                if (! $retryable) {
                    throw $e;
                }
                if ($attempt >= 6) {
                    throw new BookingException('BUSY', 'The system is busy. Please try again.', 503);
                }
                usleep(random_int(2000, 25000) * $attempt);
            }
        }
    }

    /** The user lets go of their own hold (cancel, or picked another slot). */
    public function release(User $user, int $holdId): void
    {
        DB::transaction(function () use ($user, $holdId) {
            $hold = SlotHold::query()->where('id', $holdId)->where('user_id', $user->id)->lockForUpdate()->first();
            if ($hold === null) {
                return;
            }
            DB::table('slot_occupancies')->where('slot_hold_id', $hold->id)->delete();
            $hold->delete();
        }, 3);
    }

    /** The user's live hold, if any (refresh mid-booking resumes it, F13). */
    public function current(User $user): ?SlotHold
    {
        return SlotHold::query()->where('user_id', $user->id)->where('expires_at', '>', $this->clock->now()->format('Y-m-d H:i:s'))->first();
    }

    /** Housekeeping only: expired holds never block anybody (create() treats them as free). Returns how many were removed. */
    public function cleanupExpired(): int
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');

        return DB::transaction(function () use ($now) {
            $ids = DB::table('slot_holds')->where('expires_at', '<=', $now)->lockForUpdate()->pluck('id');
            if ($ids->isEmpty()) {
                return 0;
            }
            DB::table('slot_occupancies')->whereIn('slot_hold_id', $ids)->delete();

            return DB::table('slot_holds')->whereIn('id', $ids)->delete();
        }, 3);
    }

    private function assertAllowed(User $user, string $date, int $slot): void
    {
        if (! $this->permissions->can($user, 'booking.create')) {
            abort(403);
        }
        // throws InvalidArgumentException for a bad date or slot
        if ($this->clock->isEnded($date, $slot)) {
            throw BookingException::pastSlot();
        }
        if (! $this->permissions->can($user, 'booking.book_far')) {
            $days = (int) $this->settings->get('staff_advance_days');
            if ($date > $this->clock->addDays($this->clock->today(), $days)) {
                throw BookingException::beyondLimit($days);
            }
        }
    }

    private function isDuplicate(QueryException $e): bool
    {
        return in_array($e->errorInfo[1] ?? null, [1062], true) || ($e->errorInfo[0] ?? '') === '23000';
    }
}
