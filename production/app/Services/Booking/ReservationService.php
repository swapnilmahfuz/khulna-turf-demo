<?php

namespace App\Services\Booking;

use App\Exceptions\BookingException;
use App\Models\SlotReservation;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use App\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Reserved" slots (R48). Staff or the Owner keep a slot for a customer without any payment.
 * The slot stays locked by the same primary key of slot_occupancies (kind 'reserved'), so double booking is still impossible.
 * No SMS is ever sent for a reservation. Only people release it; when the slot's time is over the system marks it Expired.
 */
class ReservationService
{
    public function __construct(private BusinessClock $clock, private PermissionService $permissions, private Audit $audit) {}

    /** Turn the user's own live hold into a reservation. Same request_key again returns the same reservation. */
    public function reserve(User $user, array $in): SlotReservation
    {
        abort_unless($this->permissions->can($user, 'booking.create'), 403);
        $key = trim((string) ($in['request_key'] ?? ''));
        if ($key === '' || strlen($key) > 36) {
            throw BookingException::invalid('The request key is missing. Reload the page and try again.');
        }
        $name = trim((string) ($in['name'] ?? ''));
        $mobile = Phone::normalize((string) ($in['mobile'] ?? '')) ?? '';
        $note = trim((string) ($in['note'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            throw BookingException::invalid('Enter the customer name (up to 100 characters).');
        }
        if (! preg_match('/^01[3-9]\d{8}$/', $mobile)) {
            throw BookingException::invalid('Enter a valid mobile number (01XXXXXXXXX or +8801XXXXXXXXX).');
        }
        if (mb_strlen($note) > 200) {
            throw BookingException::invalid('The note can be up to 200 characters.');
        }

        return DB::transaction(function () use ($user, $in, $key, $name, $mobile, $note) {
            $holdId = (int) ($in['hold_id'] ?? 0);
            $hold = DB::table('slot_holds')->where('id', $holdId)->where('user_id', $user->id)->lockForUpdate()->first();
            if ($hold === null) {
                $again = SlotReservation::query()->where('request_key', $key)->lockForUpdate()->first();
                if ($again !== null) {
                    return $again;
                }
                throw BookingException::holdExpired();
            }
            $now = $this->clock->now();
            $date = substr((string) $hold->slot_date, 0, 10);
            $slot = (int) $hold->slot_no;
            $pk = ['turf_id' => $hold->turf_id, 'slot_date' => $date, 'slot_no' => $slot];
            $occ = DB::table('slot_occupancies')->where($pk)->lockForUpdate()->first();
            if ($occ === null || $occ->kind !== 'hold' || (int) $occ->slot_hold_id !== (int) $hold->id || $hold->expires_at <= $now->format('Y-m-d H:i:s')) {
                throw BookingException::holdExpired();
            }
            if ($this->clock->isEnded($date, $slot, $now)) {
                throw BookingException::pastSlot();
            }
            $id = DB::table('slot_reservations')->insertGetId($pk + [
                'customer_name' => $name, 'customer_mobile' => $mobile, 'note' => $note === '' ? null : $note, 'status' => 'active', 'request_key' => $key,
                'reserved_by' => $user->id, 'reserved_at' => $now->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
            ]);
            // the same row, the same primary key: hold -> reserved (no timer any more)
            DB::table('slot_occupancies')->where($pk)->update(['kind' => 'reserved', 'slot_hold_id' => null, 'expires_at' => null, 'updated_at' => now()]);
            DB::table('slot_holds')->where('id', $hold->id)->delete();

            $r = SlotReservation::findOrFail($id);
            $this->audit->record('reservation.create', $r, null, ['slot' => "{$date} #{$slot}", 'name' => $name, 'mobile' => $mobile], $user);

            return $r;
        }, 3);
    }

    /** Let the slot go. Staff and Owner may release any reservation; who did it is recorded. Releasing twice is harmless. */
    public function release(User $user, int $id): SlotReservation
    {
        abort_unless($this->permissions->can($user, 'booking.create'), 403);

        return DB::transaction(function () use ($user, $id) {
            $r = SlotReservation::query()->whereKey($id)->lockForUpdate()->first();
            abort_if($r === null, 404);
            if ($r->status !== 'active') {
                return $r;
            }
            DB::table('slot_occupancies')->where(['turf_id' => $r->turf_id, 'slot_date' => $r->slot_date->format('Y-m-d'), 'slot_no' => $r->slot_no, 'kind' => 'reserved'])->delete();
            $r->update(['status' => 'released', 'released_by' => $user->id, 'released_at' => $this->clock->now()->format('Y-m-d H:i:s')]);
            $this->audit->record('reservation.release', $r, ['status' => 'active'], ['status' => 'released'], $user);

            return $r;
        }, 3);
    }

    /** Cron, every minute: a reservation whose slot time is over becomes Expired and the slot row is cleared. Returns how many. */
    public function expireEnded(): int
    {
        $n = 0;
        $ids = DB::table('slot_reservations')->where('status', 'active')->where('slot_date', '<=', $this->clock->today())->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$n) {
                $r = SlotReservation::query()->whereKey($id)->lockForUpdate()->first();
                if ($r === null || $r->status !== 'active' || ! $this->clock->isEnded($r->slot_date->format('Y-m-d'), $r->slot_no)) {
                    return;
                }
                DB::table('slot_occupancies')->where(['turf_id' => $r->turf_id, 'slot_date' => $r->slot_date->format('Y-m-d'), 'slot_no' => $r->slot_no, 'kind' => 'reserved'])->delete();
                $r->update(['status' => 'expired', 'released_at' => $this->clock->now()->format('Y-m-d H:i:s')]);
                $this->audit->record('reservation.expire', $r, ['status' => 'active'], ['status' => 'expired'], null);
                $n++;
            }, 3);
        }

        return $n;
    }

    /** @return Collection<int,object> active reservations from today on, with who reserved them */
    public function active(): Collection
    {
        return DB::table('slot_reservations as r')->join('users as u', 'u.id', '=', 'r.reserved_by')->where('r.status', 'active')
            ->orderBy('r.slot_date')->orderBy('r.slot_no')->get(['r.*', 'u.name as reserved_by_name']);
    }

    /** The last few reservations that are over (released, used or expired), so the Owner can see what happened. */
    public function recentClosed(int $limit = 15): Collection
    {
        return DB::table('slot_reservations as r')->join('users as u', 'u.id', '=', 'r.reserved_by')->leftJoin('users as x', 'x.id', '=', 'r.released_by')
            ->leftJoin('bookings as b', 'b.id', '=', 'r.booking_id')->where('r.status', '!=', 'active')->orderByDesc('r.updated_at')->orderByDesc('r.id')->limit($limit)
            ->get(['r.*', 'u.name as reserved_by_name', 'x.name as released_by_name', 'b.code as booking_code']);
    }
}
