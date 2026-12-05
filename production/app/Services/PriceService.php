<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\DateSlotPrice;
use App\Models\SlotPrice;
use App\Models\Turf;
use App\Models\User;
use App\Models\WeekdaySlotPrice;
use App\Support\BusinessClock;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

/**
 * Slot prices with built-in history (docs/05 §2, R37). The price of a slot on a date is, strongest first:
 * 1. an exception price for that date and slot (an event, Eid...), 2. the price of that weekday and slot, 3. the starting price table.
 * A change inserts a new row. Changes need the unlock (the Owner's password); saving locks again.
 */
class PriceService
{
    public const UNLOCK_MINUTES = 15;

    public function __construct(private BusinessClock $clock, private Audit $audit, private PermissionService $permissions, private Settings $settings) {}

    public function current(int $turfId, string $dayType, int $slot, ?CarbonInterface $at = null): int
    {
        $at ??= $this->clock->now();
        $price = SlotPrice::query()
            ->where('turf_id', $turfId)->where('day_type', $dayType)->where('slot_no', $slot)
            ->where('effective_from', '<=', $at->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->value('price');
        if ($price === null) {
            throw new InvalidArgumentException("No price is set for {$dayType} slot {$slot}.");
        }

        return (int) $price;
    }

    /** The list price of a slot on a calendar date. */
    public function forDate(int $turfId, string $date, int $slot, ?CarbonInterface $at = null): int
    {
        return $this->explain($turfId, $date, $slot, $at)['price'];
    }

    /** @return array{price:int,source:string,reason:?string} source: date | weekday | default */
    public function explain(int $turfId, string $date, int $slot, ?CarbonInterface $at = null): array
    {
        $ex = DateSlotPrice::query()->where(['turf_id' => $turfId, 'price_date' => $date, 'slot_no' => $slot])->orderByDesc('id')->first();
        if ($ex !== null && $ex->price !== null) {
            return ['price' => (int) $ex->price, 'source' => 'date', 'reason' => $ex->reason];
        }
        $at ??= $this->clock->now();
        $iso = (int) Carbon::parse($date, config('app.timezone'))->isoWeekday();
        $w = WeekdaySlotPrice::query()->where(['turf_id' => $turfId, 'weekday' => $iso, 'slot_no' => $slot])
            ->where('effective_from', '<=', $at->copy()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
            ->orderByDesc('effective_from')->orderByDesc('id')->value('price');
        if ($w !== null) {
            return ['price' => (int) $w, 'source' => 'weekday', 'reason' => null];
        }

        return ['price' => $this->current($turfId, $this->clock->dayType($date), $slot, $at), 'source' => 'default', 'reason' => null];
    }

    /** The STARTING price table (weekday / weekend). Used for first set-up and as the fallback; the Owner's screen uses setWeekday(). */
    /** Owner (or Staff with prices.edit) changes one price. Whole taka, above 0. No row is changed if the price is the same. */
    public function set(User $by, int $turfId, string $dayType, int $slot, int $price): ?SlotPrice
    {
        abort_unless($this->permissions->can($by, 'prices.edit'), 403);
        if (! in_array($dayType, ['weekday', 'weekend'], true) || $slot < 1 || $slot > 16 || $price < 1 || $price > 1_000_000) {
            throw new InvalidArgumentException('Choose weekday or weekend, a slot from 1 to 16 and a price of at least ৳1.');
        }

        return DB::transaction(function () use ($by, $turfId, $dayType, $slot, $price) {
            $old = SlotPrice::query()->where('turf_id', $turfId)->where('day_type', $dayType)->where('slot_no', $slot)
                ->orderByDesc('effective_from')->orderByDesc('id')->lockForUpdate()->first();
            if ($old !== null && $old->price === $price) {
                return null;
            }
            $row = SlotPrice::create([
                'turf_id' => $turfId, 'day_type' => $dayType, 'slot_no' => $slot, 'price' => $price,
                'effective_from' => $this->clock->now()->format('Y-m-d H:i:s'), 'created_by' => $by->id,
            ]);
            $this->audit->record('price.change', $row, $old ? ['price' => $old->price] : null, ['price' => $price, 'day_type' => $dayType, 'slot_no' => $slot], $by);

            return $row;
        });
    }

    /** The weekday x slot table for the screen: [iso weekday][slot] => ['price','source','reason'] for a sample date of that weekday. */
    public function matrix(int $turfId): array
    {
        $out = [];
        $today = $this->clock->today();
        for ($iso = 1; $iso <= 7; $iso++) {
            $sample = Carbon::parse($today, config('app.timezone'));
            while ((int) $sample->isoWeekday() !== $iso) {
                $sample = $sample->addDay();
            }
            for ($n = 1; $n <= 16; $n++) {
                // the weekday price itself, never an exception of the sample date
                $w = WeekdaySlotPrice::query()->where(['turf_id' => $turfId, 'weekday' => $iso, 'slot_no' => $n])
                    ->where('effective_from', '<=', $this->clock->now()->format('Y-m-d H:i:s'))->orderByDesc('effective_from')->orderByDesc('id')->value('price');
                $out[$iso][$n] = (int) ($w ?? $this->current($turfId, $this->clock->dayType($sample->format('Y-m-d')), $n));
            }
        }

        return $out;
    }

    /** The lowest REGULAR price on the weekly price table (no special-date offers). The public "From" box shows this (R50). */
    public function regularLowest(int $turfId): int
    {
        return min(array_map('min', $this->matrix($turfId)));
    }

    // ---------------- lock (R37): prices are locked; the Owner's password opens them for 15 minutes or one save ----------------

    public function isUnlockedFor(User $user): bool
    {
        $u = $this->settings->get('prices_unlock');

        return is_array($u) && (int) ($u['user_id'] ?? 0) === $user->id && ($u['until'] ?? '') > $this->clock->now()->format('Y-m-d H:i:s');
    }

    public function unlockedUntil(User $user): ?string
    {
        return $this->isUnlockedFor($user) ? $this->settings->get('prices_unlock')['until'] : null;
    }

    /** @throws BookingException with code PRICES_LOCKED / TOO_MANY_TRIES / WRONG_PASSWORD */
    public function unlock(User $user, string $password): void
    {
        abort_unless($this->permissions->can($user, 'prices.edit'), 403);
        $key = 'price-unlock:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new BookingException('TOO_MANY_TRIES', 'Too many wrong passwords. Wait '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minute(s) and try again.', 429);
        }
        if (! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, 900);
            $this->audit->record('price.unlock_failed', ['users', $user->id], null, null, $user);
            throw new BookingException('WRONG_PASSWORD', 'The password is not correct.', 422);
        }
        RateLimiter::clear($key);
        $this->settings->set('prices_unlock', ['user_id' => $user->id, 'until' => $this->clock->now()->addMinutes(self::UNLOCK_MINUTES)->format('Y-m-d H:i:s')], $user);
        $this->audit->record('price.unlock', ['users', $user->id], null, null, $user);
    }

    public function lock(User $user): void
    {
        if ($this->settings->get('prices_unlock') !== null) {
            $this->settings->set('prices_unlock', null, $user);
        }
    }

    private function requireUnlocked(User $by): void
    {
        abort_unless($this->permissions->can($by, 'prices.edit'), 403);
        if (! $this->isUnlockedFor($by)) {
            throw new BookingException('PRICES_LOCKED', 'Prices are locked. Unlock them with your password first.', 423);
        }
    }

    private function check(int $slot, ?int $price): void
    {
        if ($slot < 1 || $slot > 16 || ($price !== null && ($price < 1 || $price > 1_000_000))) {
            throw new InvalidArgumentException('Choose a slot from 1 to 16 and a price of at least ৳1.');
        }
    }

    /**
     * Save the whole weekday x slot table in one go ([iso weekday][slot] => price). Only cells that really changed are written.
     * Locks again afterwards. Returns how many prices changed.
     */
    public function saveMatrix(User $by, int $turfId, array $cells): int
    {
        $this->requireUnlocked($by);
        $changed = 0;
        DB::transaction(function () use ($by, $turfId, $cells, &$changed) {
            $now = $this->clock->now()->format('Y-m-d H:i:s');
            $before = $this->matrix($turfId);
            foreach ($cells as $iso => $slots) {
                foreach ($slots as $slot => $price) {
                    $iso = (int) $iso;
                    $slot = (int) $slot;
                    $price = (int) $price;
                    $this->check($slot, $price);
                    if ($iso < 1 || $iso > 7) {
                        throw new InvalidArgumentException('Choose a weekday.');
                    }
                    if (($before[$iso][$slot] ?? null) === $price) {
                        continue;
                    }
                    $row = WeekdaySlotPrice::create(['turf_id' => $turfId, 'weekday' => $iso, 'slot_no' => $slot, 'price' => $price, 'effective_from' => $now, 'created_by' => $by->id]);
                    $this->audit->record('price.change', $row, ['price' => $before[$iso][$slot] ?? null], ['price' => $price, 'weekday' => $iso, 'slot_no' => $slot], $by);
                    $changed++;
                }
            }
        });
        $this->lock($by);

        return $changed;
    }

    /** An exception price for one date and one or more slots. Today or later, up to 400 days ahead. Locks again afterwards. */
    public function setExceptions(User $by, int $turfId, string $date, array $slots, int $price, string $reason): void
    {
        $this->requireUnlocked($by);
        $this->checkDate($date);
        $slots = array_values(array_unique(array_map('intval', $slots)));
        if ($slots === []) {
            throw new InvalidArgumentException('Choose at least one slot.');
        }
        foreach ($slots as $slot) {
            $this->check($slot, $price);
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 150) {
            throw new InvalidArgumentException('Write the reason (for example "Eid day"), up to 150 characters.');
        }
        DB::transaction(function () use ($by, $turfId, $date, $slots, $price, $reason) {
            foreach ($slots as $slot) {
                $old = DateSlotPrice::query()->where(['turf_id' => $turfId, 'price_date' => $date, 'slot_no' => $slot])->orderByDesc('id')->lockForUpdate()->first();
                $row = DateSlotPrice::create(['turf_id' => $turfId, 'price_date' => $date, 'slot_no' => $slot, 'price' => $price, 'reason' => $reason, 'created_by' => $by->id]);
                $this->audit->record('price.exception', $row, $old ? ['price' => $old->price] : null, ['price' => $price, 'date' => $date, 'slot_no' => $slot, 'reason' => $reason], $by);
            }
        });
        $this->lock($by);
    }

    public function clearException(User $by, int $turfId, string $date, int $slot): void
    {
        $this->requireUnlocked($by);
        $this->check($slot, null);
        DB::transaction(function () use ($by, $turfId, $date, $slot) {
            $old = DateSlotPrice::query()->where(['turf_id' => $turfId, 'price_date' => $date, 'slot_no' => $slot])->orderByDesc('id')->lockForUpdate()->first();
            if ($old === null || $old->price === null) {
                return;
            }
            $row = DateSlotPrice::create(['turf_id' => $turfId, 'price_date' => $date, 'slot_no' => $slot, 'price' => null, 'reason' => 'removed', 'created_by' => $by->id]);
            $this->audit->record('price.exception_removed', $row, ['price' => $old->price], null, $by);
        });
        $this->lock($by);
    }

    /** Exceptions that still matter (today or later), newest dates first is not needed: soonest first. */
    public function exceptions(int $turfId): array
    {
        $today = $this->clock->today();
        $rows = DateSlotPrice::query()->where('turf_id', $turfId)->where('price_date', '>=', $today)->orderBy('price_date')->orderBy('slot_no')->orderBy('id')->get();
        $latest = [];
        foreach ($rows as $r) {
            $latest[$r->price_date->format('Y-m-d').'|'.$r->slot_no] = $r;
        }

        return array_values(array_filter($latest, fn ($r) => $r->price !== null));
    }

    private function checkDate(string $date): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || date('Y-m-d', strtotime($date)) !== $date) {
            throw new InvalidArgumentException('Choose a valid date.');
        }
        if ($date < $this->clock->today() || $date > $this->clock->addDays($this->clock->today(), 400)) {
            throw new InvalidArgumentException('Choose a date from today up to 400 days ahead.');
        }
    }

    /** HOT is only a label on the slot (it shows on the calendar and the public page). It does not change the price. */
    public function setHot(User $by, int $turfId, int $slot, bool $hot): void
    {
        abort_unless($this->permissions->can($by, 'prices.edit'), 403);
        $this->check($slot, null);
        $row = DB::table('slot_definitions')->where(['turf_id' => $turfId, 'slot_no' => $slot])->first();
        if ($row === null || (bool) $row->is_hot === $hot) {
            return;
        }
        DB::table('slot_definitions')->where('id', $row->id)->update(['is_hot' => $hot, 'updated_at' => now()]);
        $this->audit->record('slot.hot', ['slot_definitions', $row->id], ['is_hot' => (bool) $row->is_hot], ['is_hot' => $hot, 'slot_no' => $slot], $by);
    }

    /** @return array<int,bool> slot => is HOT */
    public function hotSlots(int $turfId): array
    {
        return DB::table('slot_definitions')->where('turf_id', $turfId)->pluck('is_hot', 'slot_no')->map(fn ($v) => (bool) $v)->all();
    }

    public function mainTurfId(): int
    {
        return Turf::main()->id;
    }
}
