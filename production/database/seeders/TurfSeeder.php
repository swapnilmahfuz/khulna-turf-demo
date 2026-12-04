<?php

namespace Database\Seeders;

use App\Models\SlotPrice;
use App\Models\Turf;
use App\Models\User;
use App\Services\Settings;
use App\Support\BusinessClock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** One turf, its 16 slots (00:00 → 24:00, R20), the starting prices and default settings. Safe to run again. */
class TurfSeeder extends Seeder
{
    /** Starting prices (the same as the demo): weekday ৳1,800, weekend ৳2,200, evening slots 13–16 (18:00–24:00) ৳400 more. */
    public const WEEKDAY = 1800;

    public const WEEKEND = 2200;

    public const EVENING_EXTRA = 400;

    public function run(): void
    {
        $clock = app(BusinessClock::class);
        $turf = Turf::query()->firstOrCreate(['code' => config('turf.turf.code')], ['name' => config('turf.turf.name'), 'timezone' => 'Asia/Dhaka', 'is_active' => true]);

        foreach (range(1, 16) as $n) {
            $l = $clock->slotLabels($n);
            $exists = DB::table('slot_definitions')->where(['turf_id' => $turf->id, 'slot_no' => $n])->exists();
            DB::table('slot_definitions')->updateOrInsert(['turf_id' => $turf->id, 'slot_no' => $n], [
                'start_time' => $l['start24'].':00', 'end_time' => $l['end24'].':00', 'crosses_midnight' => false, 'updated_at' => now(), 'created_at' => now(),
            ] + ($exists ? [] : ['is_hot' => $n >= 13]));   // the evening slots (18:00-24:00) start as HOT; the Owner can change it
        }

        $owner = User::query()->where('role', 'owner')->orderBy('id')->firstOrFail();
        foreach (['weekday' => self::WEEKDAY, 'weekend' => self::WEEKEND] as $type => $base) {
            foreach (range(1, 16) as $n) {
                $exists = SlotPrice::query()->where(['turf_id' => $turf->id, 'day_type' => $type, 'slot_no' => $n])->exists();
                if (! $exists) {
                    SlotPrice::create([
                        'turf_id' => $turf->id, 'day_type' => $type, 'slot_no' => $n,
                        'price' => $base + ($n >= 13 ? self::EVENING_EXTRA : 0),
                        'effective_from' => '2020-01-01 00:00:00', 'created_by' => $owner->id,   // the starting prices have always applied
                    ]);
                }
            }
        }

        foreach (['Salary', 'Electricity', 'Maintenance', 'Equipment', 'Rent', 'Refreshments', 'Cleaning', 'Other'] as $name) {
            DB::table('expense_categories')->updateOrInsert(['turf_id' => $turf->id, 'name' => $name], ['updated_at' => now(), 'created_at' => now()]);
        }

        DB::table('streaming_settings')->updateOrInsert(['turf_id' => $turf->id], ['camera_live' => false, 'public_live_enabled' => false, 'watch_grace_minutes' => 10, 'updated_at' => now(), 'created_at' => now()]);

        $settings = app(Settings::class);
        foreach (Settings::DEFAULTS as $key => $value) {
            if (! DB::table('system_settings')->whereNull('turf_id')->where('key', $key)->exists()) {
                $settings->set($key, $value, $owner);
            }
        }
    }
}
