<?php

namespace App\Services;

use App\Models\SlotPrice;
use App\Models\Turf;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Slot prices with built-in history (docs/05 §2): a change inserts a new row; the current price is the newest row not in the future. */
class PriceService
{
    public function __construct(private BusinessClock $clock, private Audit $audit, private PermissionService $permissions) {}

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

    /** The list price of a slot on a calendar date (weekday/weekend comes from the date, R20). */
    public function forDate(int $turfId, string $date, int $slot, ?CarbonInterface $at = null): int
    {
        return $this->current($turfId, $this->clock->dayType($date), $slot, $at);
    }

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

    /** The whole price table as [day_type][slot] => price, for the settings screen. */
    public function table(int $turfId): array
    {
        $out = ['weekday' => [], 'weekend' => []];
        foreach (['weekday', 'weekend'] as $type) {
            for ($n = 1; $n <= 16; $n++) {
                $out[$type][$n] = $this->current($turfId, $type, $n);
            }
        }

        return $out;
    }

    public function mainTurfId(): int
    {
        return Turf::main()->id;
    }
}
