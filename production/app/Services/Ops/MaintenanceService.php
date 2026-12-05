<?php

namespace App\Services\Ops;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use App\Support\Retry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Maintenance day (Owner only, R4, F7). Blocking a day locks every free slot of that day ONE BY ONE using the same
 * primary-key lock as bookings. A slot that is booked or actively held is NEVER overwritten: it becomes a "conflict"
 * for the Owner to resolve by hand. Any slot can be released on its own, or all at once. Everything is audited.
 */
class MaintenanceService
{
    public function __construct(private BusinessClock $clock, private Audit $audit, private PermissionService $permissions) {}

    /** @return array{id:int,blocked:int,conflicts:array<int,array<string,mixed>>,ended:int} */
    public function blockDay(User $user, string $date, string $reason): array
    {
        abort_unless($this->permissions->can($user, 'maintenance.manage'), 403);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw BookingException::invalid('Write the reason (up to 255 characters).');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || date('Y-m-d', strtotime($date)) !== $date) {
            throw BookingException::invalid('Choose a valid date.');
        }
        if ($date < $this->clock->today()) {
            throw BookingException::invalid('A past day cannot be blocked.');
        }
        $turf = Turf::main()->id;

        return Retry::onConflict(fn () => DB::transaction(function () use ($user, $date, $reason, $turf) {
            if (DB::table('maintenance_blocks')->where(['turf_id' => $turf, 'slot_date' => $date])->whereNull('released_at')->lockForUpdate()->exists()) {
                throw BookingException::invalid('This day already has a maintenance block. Release it first, or release single slots.');
            }
            $blockId = DB::table('maintenance_blocks')->insertGetId(['turf_id' => $turf, 'slot_date' => $date, 'reason' => $reason, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $now = $this->clock->now()->format('Y-m-d H:i:s');
            $blocked = 0;
            $ended = 0;
            $conflicts = [];
            for ($n = 1; $n <= 16; $n++) {
                if ($this->clock->isEnded($date, $n)) {
                    $ended++;

                    continue;   // nothing to lock in the past
                }
                $msId = DB::table('maintenance_slots')->insertGetId(['maintenance_block_id' => $blockId, 'slot_no' => $n, 'state' => 'blocked', 'created_at' => now(), 'updated_at' => now()]);
                $result = $this->lockSlot($turf, $date, $n, $msId, $now);
                if ($result === true) {
                    $blocked++;
                } else {
                    DB::table('maintenance_slots')->where('id', $msId)->update(['state' => 'conflict', 'conflict_booking_id' => $result ?: null, 'updated_at' => now()]);
                    $conflicts[] = $this->conflictInfo($n, $result);
                }
            }
            $this->audit->record('maintenance.block', ['maintenance_block', $blockId], null, ['date' => $date, 'reason' => $reason, 'blocked' => $blocked, 'conflicts' => count($conflicts)], $user);

            return ['id' => $blockId, 'blocked' => $blocked, 'conflicts' => $conflicts, 'ended' => $ended];
        }));
    }

    /**
     * Try to lock one slot. true = locked. Otherwise the id of the booking in the way (0 = an active hold).
     */
    private function lockSlot(int $turf, string $date, int $slot, int $msId, string $now): bool|int
    {
        $pk = ['turf_id' => $turf, 'slot_date' => $date, 'slot_no' => $slot];
        for ($try = 0; $try < 3; $try++) {
            try {
                DB::table('slot_occupancies')->insert($pk + ['kind' => 'block', 'maintenance_slot_id' => $msId, 'created_at' => now(), 'updated_at' => now()]);

                return true;
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                $occ = DB::table('slot_occupancies')->where($pk)->lockForUpdate()->first();
                if ($occ === null) {
                    continue;
                }
                if ($occ->kind === 'hold' && $occ->expires_at <= $now) {          // an expired hold is free
                    DB::table('slot_occupancies')->where($pk)->delete();
                    DB::table('slot_holds')->where('id', $occ->slot_hold_id)->delete();

                    continue;
                }

                // a reserved slot is left alone like an active hold (0): somebody must release it first, it is never silently overridden
                return $occ->kind === 'booking' ? (int) $occ->booking_id : 0;       // booked, actively held or already blocked: leave it alone
            }
        }

        return 0;
    }

    private function conflictInfo(int $slot, int $bookingId): array
    {
        $l = $this->clock->slotLabels($slot);
        $b = $bookingId ? DB::table('bookings')->where('id', $bookingId)->first(['code', 'customer_name_snapshot']) : null;

        return ['slot_no' => $slot, 'start' => $l['start'], 'end' => $l['end'], 'booking_code' => $b->code ?? null, 'customer' => $b->customer_name_snapshot ?? null, 'held' => $bookingId === 0];
    }

    /** Free one blocked slot. */
    public function releaseSlot(User $user, int $blockId, int $slot): void
    {
        abort_unless($this->permissions->can($user, 'maintenance.manage'), 403);
        DB::transaction(function () use ($user, $blockId, $slot) {
            $ms = DB::table('maintenance_slots')->where(['maintenance_block_id' => $blockId, 'slot_no' => $slot])->lockForUpdate()->first();
            abort_if($ms === null, 404);
            if ($ms->state === 'released') {
                return;
            }
            DB::table('slot_occupancies')->where('maintenance_slot_id', $ms->id)->where('kind', 'block')->delete();
            DB::table('maintenance_slots')->where('id', $ms->id)->update(['state' => 'released', 'released_by' => $user->id, 'released_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
            $this->closeIfEmpty($blockId);
            $this->audit->record('maintenance.release', ['maintenance_block', $blockId], ['slot' => $slot, 'state' => $ms->state], ['state' => 'released'], $user);
        }, 3);
    }

    public function releaseAll(User $user, int $blockId): int
    {
        abort_unless($this->permissions->can($user, 'maintenance.manage'), 403);

        return DB::transaction(function () use ($user, $blockId) {
            $block = DB::table('maintenance_blocks')->where('id', $blockId)->lockForUpdate()->first();
            abort_if($block === null, 404);
            $rows = DB::table('maintenance_slots')->where('maintenance_block_id', $blockId)->where('state', '!=', 'released')->lockForUpdate()->get();
            foreach ($rows as $ms) {
                DB::table('slot_occupancies')->where('maintenance_slot_id', $ms->id)->where('kind', 'block')->delete();
            }
            DB::table('maintenance_slots')->where('maintenance_block_id', $blockId)->where('state', '!=', 'released')
                ->update(['state' => 'released', 'released_by' => $user->id, 'released_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
            DB::table('maintenance_blocks')->where('id', $blockId)->update(['released_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
            $this->audit->record('maintenance.release_all', ['maintenance_block', $blockId], null, ['released' => $rows->count()], $user);

            return $rows->count();
        }, 3);
    }

    /** A conflict slot whose booking was voided meanwhile can now be blocked. */
    public function retryConflict(User $user, int $blockId, int $slot): bool
    {
        abort_unless($this->permissions->can($user, 'maintenance.manage'), 403);

        return DB::transaction(function () use ($user, $blockId, $slot) {
            $ms = DB::table('maintenance_slots')->where(['maintenance_block_id' => $blockId, 'slot_no' => $slot, 'state' => 'conflict'])->lockForUpdate()->first();
            abort_if($ms === null, 404);
            $block = DB::table('maintenance_blocks')->find($blockId);
            $r = $this->lockSlot((int) $block->turf_id, (string) $block->slot_date, $slot, (int) $ms->id, $this->clock->now()->format('Y-m-d H:i:s'));
            if ($r !== true) {
                return false;
            }
            DB::table('maintenance_slots')->where('id', $ms->id)->update(['state' => 'blocked', 'conflict_booking_id' => null, 'updated_at' => now()]);
            $this->audit->record('maintenance.block_slot', ['maintenance_block', $blockId], null, ['slot' => $slot], $user);

            return true;
        }, 3);
    }

    private function closeIfEmpty(int $blockId): void
    {
        if (! DB::table('maintenance_slots')->where('maintenance_block_id', $blockId)->where('state', '!=', 'released')->exists()) {
            DB::table('maintenance_blocks')->where('id', $blockId)->update(['released_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
        }
    }

    /** Active blocks from today on, with their slots. */
    public function upcoming(): array
    {
        $blocks = DB::table('maintenance_blocks')->where('slot_date', '>=', $this->clock->today())->orderBy('slot_date')->orderByDesc('id')->get();
        $slots = DB::table('maintenance_slots')->whereIn('maintenance_block_id', $blocks->pluck('id'))->orderBy('slot_no')->get()->groupBy('maintenance_block_id');

        return $blocks->map(function ($b) use ($slots) {
            $rows = ($slots[$b->id] ?? collect())->map(function ($s) {
                $l = $this->clock->slotLabels($s->slot_no);
                $bk = $s->conflict_booking_id ? DB::table('bookings')->where('id', $s->conflict_booking_id)->first(['code', 'customer_name_snapshot', 'status']) : null;

                return ['slot_no' => $s->slot_no, 'start' => $l['start'], 'end' => $l['end'], 'state' => $s->state, 'booking_code' => $bk->code ?? null, 'customer' => $bk->customer_name_snapshot ?? null];
            })->all();

            return ['id' => $b->id, 'date' => (string) $b->slot_date, 'reason' => $b->reason, 'active' => $b->released_at === null, 'slots' => $rows];
        })->all();
    }
}
