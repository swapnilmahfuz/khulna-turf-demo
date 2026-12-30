<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Models\Customer;
use App\Models\Turf;
use App\Services\Booking\HoldService;
use App\Services\Booking\SlotService;
use App\Services\OfferService;
use App\Services\PriceService;
use App\Support\BusinessClock;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** JSON used by the calendar (polling every 10 s) and the booking form. docs/07. */
class SlotApiController extends Controller
{
    public function slots(Request $request, SlotService $slots, BusinessClock $clock): JsonResponse
    {
        $date = $this->date($request, $clock);
        $list = $slots->forDate($date, $request->user()->id);

        return response()->json(['date' => $date, 'server_now' => $clock->now()->format('Y-m-d H:i:s'), 'summary' => $slots->summary($list), 'slots' => SlotService::machineTimes($list)]);
    }

    public function hold(Request $request, HoldService $holds, BusinessClock $clock): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'slot_no' => ['required', 'integer', 'between:1,16']]);
        $hold = $holds->create($request->user(), $data['date'], (int) $data['slot_no']);
        $list = app(PriceService::class)->forDate(Turf::main()->id, $data['date'], (int) $data['slot_no']);
        $of = app(OfferService::class)->forSlot(Turf::main()->id, $data['date'], (int) $data['slot_no'], $list);

        return response()->json($hold + ['price' => $list - $of['amount'], 'list_price' => $list, 'offer' => $of['amount']], 201);
    }

    public function release(Request $request, HoldService $holds, int $id): JsonResponse
    {
        $holds->release($request->user(), $id);

        return response()->json(['released' => true]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $mobile = Phone::normalize((string) $request->query('mobile'));
        if ($mobile === null) {
            throw new BookingException('INVALID', 'Enter a valid mobile number.', 422);
        }
        $c = Customer::query()->where('mobile', $mobile)->first();

        return response()->json(['name' => $c?->name]);   // 200 with null when unknown (a 404 would be logged as an error by every browser)
    }

    private function date(Request $request, BusinessClock $clock): string
    {
        $date = (string) $request->query('date', $clock->today());
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new BookingException('INVALID', 'Choose a valid date.', 422);
        }

        return $date;
    }
}
