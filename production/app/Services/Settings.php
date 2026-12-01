<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** system_settings (docs/05 §9). Values are JSON; a missing key falls back to DEFAULTS. Every change is audited. */
class Settings
{
    public const DEFAULTS = [
        'staff_advance_days' => 60,          // R14
        'hold_minutes' => 5,
        'receipt_footer' => 'Thank you for playing at Khulna Turf.',
        'contact_phone' => '',                // shown on the public site (R25)
        'cash_tolerance' => 100,              // R21
        'public_slots_days' => 60,            // R24
        'online_booking_enabled' => false,    // R37: the Owner switches online booking on
        'online_min_advance' => 500,          // R37: the least a customer pays online (taka)
        'online_hold_minutes' => 5,           // R37: how long a slot is held while the customer is at the payment page
    ];

    public function __construct(private Audit $audit) {}

    public function get(string $key, mixed $default = null, ?int $turfId = null): mixed
    {
        $row = DB::table('system_settings')->where('key', $key)
            ->when($turfId === null, fn ($q) => $q->whereNull('turf_id'), fn ($q) => $q->where('turf_id', $turfId))
            ->first();

        if ($row !== null) {
            return json_decode($row->value, true);
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public function set(string $key, mixed $value, ?User $by = null, ?int $turfId = null): void
    {
        DB::transaction(function () use ($key, $value, $by, $turfId) {
            $before = $this->get($key, null, $turfId);
            $exists = DB::table('system_settings')->where('key', $key)
                ->when($turfId === null, fn ($q) => $q->whereNull('turf_id'), fn ($q) => $q->where('turf_id', $turfId))
                ->exists();
            $json = json_encode($value, JSON_UNESCAPED_UNICODE);
            if ($exists) {
                DB::table('system_settings')->where('key', $key)
                    ->when($turfId === null, fn ($q) => $q->whereNull('turf_id'), fn ($q) => $q->where('turf_id', $turfId))
                    ->update(['value' => $json, 'updated_at' => now()]);
            } else {
                DB::table('system_settings')->insert(['turf_id' => $turfId, 'key' => $key, 'value' => $json, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->audit->record('setting.change', ['system_setting', 0], ['key' => $key, 'value' => $before], ['key' => $key, 'value' => $value], $by);
        });
    }
}
