<?php

namespace App\Services\Public;

use App\Exceptions\BookingException;
use App\Services\Booking\SlotService;
use App\Services\Settings;
use App\Support\BusinessClock;

/**
 * What the PUBLIC may see of a date (R24): slot number, time, status and the list price. NOTHING else, ever:
 * no names, mobiles, booking codes or payment amounts. A held slot shows as "In progress" (somebody is paying for it right now, R77; it was "Booked" before); a staff-reserved slot as Reserved (no name, never bookable online); a maintenance block as Unavailable.
 * Window: today ... today + 60 days (the same as Staff).
 */
class PublicSlots
{
    public function __construct(private SlotService $slots, private BusinessClock $clock, private Settings $settings) {}

    public function maxDate(): string
    {
        return $this->clock->addDays($this->clock->today(), (int) $this->settings->get('public_slots_days'));
    }

    /** @return array<int,array{slot_no:int,start:string,end:string,status:string,price:int,hot:bool}> */
    public function forDate(string $date): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || date('Y-m-d', strtotime($date)) !== $date) {
            throw BookingException::invalid('Choose a valid date.');
        }
        if ($date < $this->clock->today() || $date > $this->maxDate()) {
            throw BookingException::dateOutOfRange((int) $this->settings->get('public_slots_days'));
        }

        return array_map(fn (array $s) => [
            'slot_no' => $s['slot_no'], 'start' => $s['start'], 'end' => $s['end'], 'start24' => $s['start24'], 'end24' => $s['end24'], 'price' => $s['price'], 'list_price' => $s['list_price'], 'offer' => $s['offer'], 'hot' => $s['hot'],
            'status' => $s['ended'] ? 'Ended' : match ($s['status']) {
                'booked' => 'Booked', 'hold' => 'In progress', 'reserved' => 'Reserved', 'blocked' => 'Unavailable', default => 'Available',
            },
        ], $this->slots->forDate($date));
    }
}
