<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\AuditLog;
use App\Models\DateSlotPrice;
use App\Models\SlotPrice;
use App\Models\User;
use App\Models\WeekdaySlotPrice;
use App\Services\PermissionService;
use App\Services\PriceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class PriceTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private PriceService $prices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->prices = app(PriceService::class);
    }

    public function test_starting_prices_match_the_demo(): void
    {
        $t = $this->turf()->id;
        $this->assertSame(1800, $this->prices->current($t, 'weekday', 1));
        $this->assertSame(1800, $this->prices->current($t, 'weekday', 12));
        $this->assertSame(2200, $this->prices->current($t, 'weekday', 13), 'evening slot 18:00');
        $this->assertSame(2200, $this->prices->current($t, 'weekend', 1));
        $this->assertSame(2600, $this->prices->current($t, 'weekend', 16));
    }

    public function test_the_price_comes_from_the_calendar_date(): void
    {
        $t = $this->turf()->id;
        $this->assertSame(1800, $this->prices->forDate($t, '2026-12-03', 16 - 4), 'Thursday');   // slot 12 = 16:30, not evening
        $this->assertSame(2200, $this->prices->forDate($t, '2026-12-04', 1), 'Friday 00:00 is weekend');
        $this->assertSame(2600, $this->prices->forDate($t, '2026-12-05', 16), 'Saturday 22:30');
        $this->assertSame(2200, $this->prices->forDate($t, '2026-12-03', 16), 'Thursday 22:30 is weekday evening');
    }

    public function test_a_change_adds_a_row_keeps_the_history_and_is_audited(): void
    {
        $t = $this->turf()->id;
        Carbon::setTestNow('2026-12-02 10:00:00');
        $row = $this->prices->set($this->owner(), $t, 'weekday', 5, 2000);
        $this->assertSame(2000, $this->prices->current($t, 'weekday', 5));
        $this->assertSame(2, SlotPrice::query()->where(['turf_id' => $t, 'day_type' => 'weekday', 'slot_no' => 5])->count(), 'old row is kept');
        $this->assertSame(1800, $this->prices->current($t, 'weekday', 5, Carbon::parse('2026-12-02 09:59:00')), 'the price an hour ago');
        $this->assertDatabaseHas('audit_logs', ['action' => 'price.change', 'subject_id' => $row->id]);
        $log = AuditLog::query()->where('action', 'price.change')->latest('id')->first();
        $this->assertSame(1800, $log->before['price']);
        $this->assertSame(2000, $log->after['price']);
    }

    public function test_a_second_change_in_the_same_second_still_wins(): void
    {
        $t = $this->turf()->id;
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->prices->set($this->owner(), $t, 'weekend', 3, 2300);
        $this->prices->set($this->owner(), $t, 'weekend', 3, 2400);
        $this->assertSame(2400, $this->prices->current($t, 'weekend', 3));
    }

    public function test_an_unchanged_price_adds_no_row(): void
    {
        $t = $this->turf()->id;
        $this->assertNull($this->prices->set($this->owner(), $t, 'weekday', 1, 1800));
        $this->assertSame(1, SlotPrice::query()->where(['turf_id' => $t, 'day_type' => 'weekday', 'slot_no' => 1])->count());
    }

    public function test_bad_prices_are_refused(): void
    {
        $t = $this->turf()->id;
        foreach ([[0, 'weekday', 1], [-5, 'weekday', 1], [1500, 'weekday', 0], [1500, 'weekday', 17], [1500, 'holiday', 1]] as [$price, $type, $slot]) {
            try {
                $this->prices->set($this->owner(), $t, $type, $slot, $price);
                $this->fail("accepted {$price} {$type} {$slot}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_price_rows_cannot_be_edited_or_deleted(): void
    {
        $row = SlotPrice::query()->firstOrFail();
        try {
            $row->update(['price' => 1]);
            $this->fail('edited');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(LogicException::class);
        $row->delete();
    }

    public function test_staff_cannot_change_prices_until_the_owner_grants_prices_edit(): void
    {
        $staff = $this->staff();
        $t = $this->turf()->id;
        try {
            $this->prices->set($staff, $t, 'weekday', 1, 1900);
            $this->fail('Staff changed a price');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->actingAs($staff)->get('/prices')->assertForbidden();
        app(PermissionService::class)->setUserOverride($this->owner(), $staff, 'prices.edit', true);
        $this->assertNotNull($this->prices->set($staff, $t, 'weekday', 1, 1900));
        $this->actingAs($staff)->get('/prices')->assertOk()->assertSee('1900');
        $this->actingAs($staff)->get('/settings')->assertForbidden();
    }

    // ---------------- R37: weekday x slot, exceptions, lock, HOT ----------------

    private function unlocked(?User $u = null): User
    {
        $u ??= $this->owner();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->prices->unlock($u, 'owner-test-password');

        return $u;
    }

    public function test_a_weekday_price_beats_the_starting_table_and_a_date_exception_beats_both(): void
    {
        $t = $this->turf()->id;
        $o = $this->unlocked();
        $this->assertSame(['price' => 1800, 'source' => 'default', 'reason' => null], $this->prices->explain($t, '2026-12-07', 3), 'a Monday, starting price');
        $this->assertSame(1, $this->prices->saveMatrix($o, $t, [1 => [3 => 2000]]));          // Monday slot 3
        $this->assertSame(2000, $this->prices->forDate($t, '2026-12-07', 3));
        $this->assertSame(2000, $this->prices->forDate($t, '2026-12-14', 3), 'every Monday');
        $this->assertSame(1800, $this->prices->forDate($t, '2026-12-08', 3), 'Tuesday is untouched');
        $this->prices->unlock($o, 'owner-test-password');
        $this->prices->setExceptions($o, $t, '2026-12-07', [3, 4], 3333, 'Match night');
        $this->assertSame(['price' => 3333, 'source' => 'date', 'reason' => 'Match night'], $this->prices->explain($t, '2026-12-07', 3));
        $this->assertSame(3333, $this->prices->forDate($t, '2026-12-07', 4));
        $this->assertSame(2000, $this->prices->forDate($t, '2026-12-14', 3), 'only that date');
        $this->prices->unlock($o, 'owner-test-password');
        $this->prices->clearException($o, $t, '2026-12-07', 3);
        $this->assertSame(2000, $this->prices->forDate($t, '2026-12-07', 3), 'back to the weekday price');
        $this->assertSame(3333, $this->prices->forDate($t, '2026-12-07', 4), 'slot 4 still has its exception');
        $this->assertSame(3, DateSlotPrice::query()->count(), 'history is kept, nothing deleted');
        $this->assertCount(1, $this->prices->exceptions($t));
    }

    public function test_prices_are_locked_until_the_owner_types_the_password_and_lock_again_after_saving(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $t = $this->turf()->id;
        $o = $this->owner();
        $code = function (callable $f) {
            try {
                $f();
            } catch (BookingException $e) {
                return $e->errorCode;
            }

            return null;
        };
        $this->assertSame('PRICES_LOCKED', $code(fn () => $this->prices->saveMatrix($o, $t, [1 => [1 => 1900]])));
        $this->assertSame('PRICES_LOCKED', $code(fn () => $this->prices->setExceptions($o, $t, '2026-12-10', [1], 2000, 'x')));
        $this->assertSame('WRONG_PASSWORD', $code(fn () => $this->prices->unlock($o, 'not-it')));
        $this->assertFalse($this->prices->isUnlockedFor($o));
        $this->prices->unlock($o, 'owner-test-password');
        $this->assertTrue($this->prices->isUnlockedFor($o));
        $this->assertSame(1, $this->prices->saveMatrix($o, $t, [1 => [1 => 1900]]));
        $this->assertFalse($this->prices->isUnlockedFor($o), 'locked again right after the save');
        $this->assertSame('PRICES_LOCKED', $code(fn () => $this->prices->saveMatrix($o, $t, [1 => [1 => 1950]])));
        $this->prices->unlock($o, 'owner-test-password');
        Carbon::setTestNow('2026-12-02 10:16:00');
        $this->assertFalse($this->prices->isUnlockedFor($o), 'and by itself after 15 minutes');
        $this->assertSame('PRICES_LOCKED', $code(fn () => $this->prices->saveMatrix($o, $t, [1 => [1 => 1950]])));
        foreach (['price.unlock', 'price.unlock_failed', 'price.change'] as $a) {
            $this->assertDatabaseHas('audit_logs', ['action' => $a]);
        }
        $this->assertStringNotContainsString('password', json_encode(AuditLog::query()->where('action', 'like', 'price.unlock%')->get()->map->only(['before', 'after'])));
    }

    public function test_wrong_passwords_are_limited_and_one_person_cannot_use_anothers_unlock(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $o = $this->owner();
        for ($i = 0; $i < 5; $i++) {
            try {
                $this->prices->unlock($o, 'bad');
            } catch (BookingException $e) {
                $this->assertSame('WRONG_PASSWORD', $e->errorCode);
            }
        }
        try {
            $this->prices->unlock($o, 'owner-test-password');
            $this->fail('the right password was accepted while locked out');
        } catch (BookingException $e) {
            $this->assertSame('TOO_MANY_TRIES', $e->errorCode);
        }
        RateLimiter::clear('price-unlock:'.$o->id);
        $staff = $this->staff();
        app(PermissionService::class)->setUserOverride($o, $staff, 'prices.edit', true);
        $this->prices->unlock($o, 'owner-test-password');
        $this->assertFalse($this->prices->isUnlockedFor($staff), 'the Owner unlocking does not open it for Staff');
        $this->expectException(BookingException::class);
        $this->prices->saveMatrix($staff, $this->turf()->id, [1 => [1 => 1700]]);
    }

    public function test_bad_values_and_dates_are_refused_and_nothing_is_saved(): void
    {
        $t = $this->turf()->id;
        $o = $this->unlocked();
        foreach ([[1, 0, 1500], [1, 17, 1500], [0, 1, 1500], [8, 1, 1500], [1, 1, 0], [1, 1, 1_000_001]] as [$d, $slot, $price]) {
            try {
                $this->prices->saveMatrix($o, $t, [$d => [$slot => $price]]);
                $this->fail("accepted {$d}/{$slot}/{$price}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, WeekdaySlotPrice::query()->count());
        foreach ([['2026-12-01', 'past'], ['2028-02-01', 'too far'], ['2026-02-30', 'not a date'], ['2026-12-10', '  ']] as [$date, $reason]) {
            try {
                $this->prices->setExceptions($o, $t, $date, [1], 2000, $reason);
                $this->fail("accepted {$date} / {$reason}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, DateSlotPrice::query()->count());
    }

    public function test_a_new_price_never_touches_a_booking_already_made_and_the_booking_uses_the_new_price(): void
    {
        $t = $this->turf()->id;
        $o = $this->unlocked();
        $this->prices->saveMatrix($o, $t, [6 => [14 => 3000]]);              // Saturday slot 14
        $b = $this->bookSlot($o, '2026-12-05', 14, 500);
        $this->assertSame(3000, $b->total);
        $this->prices->unlock($o, 'owner-test-password');
        $this->prices->saveMatrix($o, $t, [6 => [14 => 3500]]);
        $this->assertSame(3000, $b->fresh()->total);
        $this->prices->unlock($o, 'owner-test-password');
        $this->prices->setExceptions($o, $t, '2026-12-12', [14], 4000, 'Final');
        $this->assertSame(4000, $this->bookSlot($o, '2026-12-12', 14, 500)->total);
    }

    public function test_the_price_page_shows_one_slot_at_a_time_with_the_time_in_brackets_and_still_saves_every_slot(): void
    {
        $html = $this->actingAs($this->owner())->get('/prices')->assertOk()->getContent();
        $this->assertStringContainsString('<option value="1">Slot 1 (12:00 am – 1:30 am)</option>', $html);
        $this->assertStringContainsString('Slot 16 (10:30 pm – 12:00 am)', $html);
        $this->assertStringContainsString('(9:00 pm – 10:30 pm) · HOT', $html, 'a HOT slot says so in the list');
        $this->assertSame(16, substr_count($html, 'class="pslot"'), 'one panel per slot');
        $this->assertSame(1, substr_count($html, 'id="slotpick"'));
        for ($n = 1; $n <= 16; $n++) {
            for ($d = 1; $d <= 7; $d++) {
                $this->assertStringContainsString('name="prices['.$d.']['.$n.']"', $html, "slot $n day $d is still in the one form");
            }
        }
        $this->assertSame(112, preg_match_all('/name="prices\[\d\]\[\d+\]"/', $html));
        $this->assertStringContainsString('js/prices.js', $html);
    }

    public function test_hot_is_only_a_label_it_starts_on_the_evening_slots_and_shows_on_both_calendars(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $t = $this->turf()->id;
        $o = $this->owner();
        $this->assertSame([13, 14, 15, 16], array_keys(array_filter($this->prices->hotSlots($t))));
        $before = $this->prices->forDate($t, '2026-12-05', 5);
        $this->prices->setHot($o, $t, 5, true);
        $this->assertSame($before, $this->prices->forDate($t, '2026-12-05', 5), 'HOT does not change the price');
        $this->assertDatabaseHas('audit_logs', ['action' => 'slot.hot']);
        $api = $this->getJson('/api/public/slots?date=2026-12-05')->assertOk()->json();
        $this->assertTrue($api[4]['hot']);
        $this->assertFalse($api[5]['hot']);
        $this->assertStringNotContainsString('mobile', json_encode($api));
        $this->actingAs($o)->get('/calendar?date=2026-12-05')->assertOk()->assertSee('class="hot"', false);
        $this->prices->setHot($o, $t, 5, false);
        $this->assertFalse($this->prices->hotSlots($t)[5]);
        $this->expectException(HttpException::class);
        $this->prices->setHot($this->staff(), $t, 5, true);
    }

    public function test_the_public_list_shows_the_exception_price(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $o = $this->unlocked();
        $this->prices->setExceptions($o, $this->turf()->id, '2026-12-05', [2], 4321, 'Eid');
        $this->assertSame(4321, $this->getJson('/api/public/slots?date=2026-12-05')->json('1.price'));
        $this->assertSame(1800, $this->getJson('/api/public/slots?date=2026-12-06')->json('1.price'), 'Sunday keeps its own price');
    }

    public function test_the_prices_screen_unlocks_saves_and_locks_again(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $o = $this->owner();
        $this->actingAs($o)->get('/prices')->assertOk()->assertSee('Prices are locked');
        $this->actingAs($o)->post('/prices', ['prices' => [1 => [1 => 1900]]])->assertSessionHasErrors('prices');
        $this->actingAs($o)->post('/prices/unlock', ['password' => 'wrong'])->assertSessionHasErrors('prices');
        $this->actingAs($o)->post('/prices/unlock', ['password' => 'owner-test-password'])->assertSessionHas('status');
        $this->actingAs($o)->get('/prices')->assertOk()->assertSee('Prices are open');
        $this->actingAs($o)->post('/prices', ['prices' => [1 => [1 => 1900]]])->assertSessionHas('status', fn ($s) => str_contains($s, '1 price(s) changed and locked again'));
        $this->assertSame(1900, $this->prices->forDate($this->turf()->id, '2026-12-07', 1));
        $this->actingAs($o)->get('/prices')->assertSee('Prices are locked');
        $this->actingAs($o)->post('/prices/unlock', ['password' => 'owner-test-password']);
        $this->actingAs($o)->post('/prices/exceptions', ['date' => '2026-12-09', 'slots' => [3, 4], 'price' => 2500, 'reason' => 'Cup final'])->assertSessionHas('status');
        $this->actingAs($o)->get('/prices')->assertSee('Cup final')->assertSee('Prices are locked');
        $this->actingAs($o)->post('/prices/hot', ['hot' => [1, 2]])->assertSessionHas('status');
        $this->assertSame([1, 2], array_keys(array_filter($this->prices->hotSlots($this->turf()->id))));
    }
}
