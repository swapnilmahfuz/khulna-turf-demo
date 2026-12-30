<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

/**
 * R80: Offers. A fixed taka amount off the price of the slots of a period of MATCH dates (all slots, or chosen slots each with its own amount).
 * Where two offers meet on the same date and slot, the bigger amount wins; they never add up. An offer can never make a slot free: the amount is
 * capped at (price - 1). The booking stores the list price, the offer amount and the total, so the books show what the offer cost.
 */
class OfferService
{
    public const MAX_DAYS = 366;

    public const NAME_MAX = 80;

    /** @var array<string,array<int,array{amount:int,name:string}>> */
    private array $dayCache = [];

    public function __construct(private BusinessClock $clock, private Audit $audit, private PriceService $prices) {}

    /** The offers that apply to a date, slot => raw amount and name (the biggest wins). @return array<int,array{amount:int,name:string}> */
    public function forDay(int $turfId, string $date): array
    {
        $k = $turfId.'|'.$date;
        if (isset($this->dayCache[$k])) {
            return $this->dayCache[$k];
        }
        $out = [];
        $offers = DB::table('offers')->where('turf_id', $turfId)->where('is_active', true)->whereNull('removed_at')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->orderBy('id')->get();
        $per = $offers->isEmpty() ? collect() : DB::table('offer_slots')->whereIn('offer_id', $offers->pluck('id'))->get()->groupBy('offer_id');
        foreach ($offers as $o) {
            $rows = $o->all_slots ? array_fill_keys(range(1, 16), (int) $o->amount) : ($per->get($o->id) ?? collect())->pluck('amount', 'slot_no')->map(fn ($a) => (int) $a)->all();
            foreach ($rows as $slot => $amount) {
                if ($amount > 0 && $amount > ($out[$slot]['amount'] ?? 0)) {
                    $out[(int) $slot] = ['amount' => $amount, 'name' => (string) $o->name];
                }
            }
        }

        return $this->dayCache[$k] = $out;
    }

    /** What is taken off one slot of one date, for this list price (never the whole price). @return array{amount:int,name:?string} */
    public function forSlot(int $turfId, string $date, int $slot, int $listPrice): array
    {
        $o = $this->forDay($turfId, $date)[$slot] ?? null;
        if ($o === null || $listPrice < 2) {
            return ['amount' => 0, 'name' => null];
        }

        return ['amount' => min($o['amount'], $listPrice - 1), 'name' => $o['name']];
    }

    public function flush(): void
    {
        $this->dayCache = [];
    }

    private function allow(User $by): void
    {
        abort_unless($by->is_active && app(PermissionService::class)->can($by, 'prices.edit'), 403);
        if (! $this->prices->isUnlockedFor($by)) {
            throw BookingException::invalid('Open the prices first: type your login password on the Prices page.');
        }
    }

    /**
     * @param  array<int,int|string>  $perSlot  slot_no => amount, used when $allSlots is false
     */
    public function create(User $by, int $turfId, string $name, string $from, string $to, bool $allSlots, int $amount, array $perSlot): int
    {
        $this->allow($by);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw BookingException::invalid('Give the offer a name (up to '.self::NAME_MAX.' characters).');
        }
        foreach ([$from, $to] as $d) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || date('Y-m-d', strtotime($d)) !== $d) {
                throw BookingException::invalid('Choose the first and the last match date.');
            }
        }
        if ($to < $from) {
            throw BookingException::invalid('The last date must not be before the first date.');
        }
        if ($to < $this->clock->today()) {
            throw BookingException::invalid('That period is already over.');
        }
        if ((int) ((strtotime($to) - strtotime($from)) / 86400) + 1 > self::MAX_DAYS) {
            throw BookingException::invalid('An offer can cover up to '.self::MAX_DAYS.' days.');
        }
        $slots = [];
        if ($allSlots) {
            if ($amount < 1 || $amount > 1000000) {
                throw BookingException::invalid('Write the discount in whole taka (1 or more).');
            }
        } else {
            foreach ($perSlot as $slot => $a) {
                $slot = (int) $slot;
                $a = (int) $a;
                if ($slot < 1 || $slot > 16 || $a < 1 || $a > 1000000) {
                    throw BookingException::invalid('Choose the slots and a discount of 1 taka or more for each.');
                }
                $slots[$slot] = $a;
            }
            if ($slots === []) {
                throw BookingException::invalid('Choose at least one slot, or tick "All slots".');
            }
            $amount = 0;
        }

        return DB::transaction(function () use ($by, $turfId, $name, $from, $to, $allSlots, $amount, $slots) {
            $id = DB::table('offers')->insertGetId(['turf_id' => $turfId, 'name' => $name, 'starts_on' => $from, 'ends_on' => $to, 'all_slots' => $allSlots, 'amount' => $amount, 'is_active' => true, 'created_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($slots as $slot => $a) {
                DB::table('offer_slots')->insert(['offer_id' => $id, 'slot_no' => $slot, 'amount' => $a, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->audit->record('offer.create', ['offers', $id], null, ['name' => $name, 'from' => $from, 'to' => $to, 'all_slots' => $allSlots, 'amount' => $amount, 'slots' => $slots], $by);
            $this->flush();

            return $id;
        }, 3);
    }

    public function setActive(User $by, int $id, bool $active): void
    {
        $this->allow($by);
        DB::transaction(function () use ($by, $id, $active) {
            $o = DB::table('offers')->where('id', $id)->whereNull('removed_at')->lockForUpdate()->first();
            abort_if($o === null, 404);
            DB::table('offers')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
            $this->audit->record($active ? 'offer.on' : 'offer.off', ['offers', $id], ['active' => (bool) $o->is_active], ['active' => $active], $by);
            $this->flush();
        }, 3);
    }

    /** An offer is never deleted: "remove" stops it for ever and keeps the row for the history. */
    public function remove(User $by, int $id): void
    {
        $this->allow($by);
        DB::transaction(function () use ($by, $id) {
            $o = DB::table('offers')->where('id', $id)->whereNull('removed_at')->lockForUpdate()->first();
            abort_if($o === null, 404);
            DB::table('offers')->where('id', $id)->update(['removed_at' => now(), 'is_active' => false, 'updated_at' => now()]);
            $this->audit->record('offer.remove', ['offers', $id], ['name' => $o->name], null, $by);
            $this->flush();
        }, 3);
    }

    /** All offers not removed, newest first, with their slots. @return array<int,object> */
    public function listing(int $turfId): array
    {
        $offers = DB::table('offers')->where('turf_id', $turfId)->whereNull('removed_at')->orderByDesc('ends_on')->orderByDesc('id')->get();
        $per = $offers->isEmpty() ? collect() : DB::table('offer_slots')->whereIn('offer_id', $offers->pluck('id'))->orderBy('slot_no')->get()->groupBy('offer_id');
        $today = $this->clock->today();

        return $offers->map(function ($o) use ($per, $today) {
            $o->slots = ($per->get($o->id) ?? collect())->all();
            $o->state = $o->ends_on < $today ? 'over' : ($o->starts_on > $today ? 'coming' : 'running');

            return $o;
        })->all();
    }
}
