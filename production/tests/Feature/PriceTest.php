<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SlotPrice;
use App\Services\PermissionService;
use App\Services\PriceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_the_prices_screen_saves_only_what_changed(): void
    {
        $t = $this->turf()->id;
        $form = ['prices' => ['weekday' => array_fill(1, 16, 1800), 'weekend' => array_fill(1, 16, 2200)]];
        for ($n = 13; $n <= 16; $n++) {
            $form['prices']['weekday'][$n] = 2200;
            $form['prices']['weekend'][$n] = 2600;
        }
        $form['prices']['weekend'][2] = 2250;
        $this->actingAs($this->owner())->post('/prices', $form)->assertSessionHas('status', fn ($s) => str_contains($s, '1 price(s) changed'));
        $this->assertSame(2250, $this->prices->current($t, 'weekend', 2));
        $this->actingAs($this->owner())->post('/prices', ['prices' => ['weekday' => [1 => 0], 'weekend' => [1 => 2200]]])->assertSessionHasErrors();
    }
}
