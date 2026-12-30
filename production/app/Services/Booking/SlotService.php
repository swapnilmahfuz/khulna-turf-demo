<?php

namespace App\Services\Booking;

use App\Models\Turf;
use App\Services\OfferService;
use App\Services\PriceService;
use App\Support\BusinessClock;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** What each of the 16 slots of a date looks like right now (the calendar and /api/slots). */
class SlotService
{
    public function __construct(private BusinessClock $clock, private PriceService $prices, private OfferService $offers) {}

    /**
     * @return array<int,array<string,mixed>>
     */
    public function forDate(string $date, ?int $viewerId = null, ?CarbonInterface $now = null): array
    {
        $now ??= $this->clock->now();
        $turf = Turf::main();
        $occ = DB::table('slot_occupancies')->where('turf_id', $turf->id)->where('slot_date', $date)->get()->keyBy('slot_no');
        $bookings = DB::table('bookings')->whereIn('id', $occ->pluck('booking_id')->filter())->get()->keyBy('id');
        $holdOwners = DB::table('slot_holds')->whereIn('id', $occ->pluck('slot_hold_id')->filter())->get()->keyBy('id');
        $reservations = DB::table('slot_reservations')->where('turf_id', $turf->id)->where('slot_date', $date)->where('status', 'active')->get()->keyBy('slot_no');
        $hot = $this->prices->hotSlots($turf->id);
        $out = [];
        for ($n = 1; $n <= 16; $n++) {
            $label = $this->clock->slotLabels($n);
            $row = ['slot_no' => $n, 'start' => $label['start'], 'end' => $label['end'], 'range' => $label['range'], 'start24' => $label['start24'], 'end24' => $label['end24'], 'next_day' => false,
                'price' => 0, 'list_price' => 0, 'offer' => 0, 'offer_name' => null, 'hot' => $hot[$n] ?? false, 'status' => 'available', 'hold' => null, 'booking' => null, 'reservation' => null,
                'ended' => $this->clock->isEnded($date, $n, $now)];
            // R80: "price" is what the customer pays (after an offer); "list_price" is the price before it
            $list = $this->prices->forDate($turf->id, $date, $n);
            $of = $this->offers->forSlot($turf->id, $date, $n, $list);
            $row['list_price'] = $list;
            $row['offer'] = $of['amount'];
            $row['offer_name'] = $of['name'];
            $row['price'] = $list - $of['amount'];
            $o = $occ->get($n);
            if ($o !== null) {
                if ($o->kind === 'booking') {
                    $b = $bookings->get($o->booking_id);
                    $row['status'] = 'booked';
                    // staff-only: the customer's name and number on the card (R67). PublicSlots copies fields one by one and never takes these.
                    $row['booking'] = ['code' => $b->code, 'name' => $b->customer_name_snapshot, 'mobile' => $b->customer_mobile_snapshot, 'due' => $b->status === 'voided' ? 0 : max(0, $b->total - ($b->paid_total - $b->refunded_total))];
                } elseif ($o->kind === 'reserved' && ($r = $reservations->get($n)) !== null) {
                    // staff-only details; PublicSlots never copies them (R24)
                    $row['status'] = 'reserved';
                    $row['reservation'] = ['id' => (int) $r->id, 'name' => $r->customer_name, 'mobile' => $r->customer_mobile, 'note' => $r->note];
                } elseif ($o->kind === 'block') {
                    $row['status'] = 'blocked';
                } elseif ($o->kind === 'hold' && $o->expires_at > $now->format('Y-m-d H:i:s')) {
                    $h = $holdOwners->get($o->slot_hold_id);
                    $mine = $h !== null && $viewerId !== null && (int) $h->user_id === $viewerId;
                    $row['status'] = 'hold';
                    $row['hold'] = ['mine' => $mine, 'expires_in' => max(0, (int) $now->diffInSeconds($o->expires_at, false))];
                }
            }
            // an ended slot that nobody booked is simply "ended"; a booked slot keeps showing as booked (its booking stays in the register)
            if ($row['ended'] && $row['status'] !== 'booked') {
                $row['reservation'] = null;
                $row['status'] = 'ended';
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * For the JSON APIs: start and end stay plain "HH:MM" (24-hour) for programs, exactly as documented in docs/07.
     * Screens show the 12-hour words ("7:30 pm") instead; see App\Support\Fmt.
     *
     * @param  array<int,array<string,mixed>>  $rows
     * @return array<int,array<string,mixed>>
     */
    public static function machineTimes(array $rows): array
    {
        return array_map(function (array $r) {
            $r['start'] = $r['start24'] ?? $r['start'];
            $r['end'] = $r['end24'] ?? $r['end'];
            unset($r['start24'], $r['end24'], $r['range']);

            return $r;
        }, $rows);
    }

    /** @return array{booked:int,available:int,hold:int,blocked:int,reserved:int,ended:int,total:int} */
    public function summary(array $slots): array
    {
        $c = ['booked' => 0, 'available' => 0, 'hold' => 0, 'blocked' => 0, 'reserved' => 0, 'ended' => 0, 'total' => count($slots)];
        foreach ($slots as $s) {
            $c[$s['status']]++;
        }

        return $c;
    }
}
