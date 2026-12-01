<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Services\Finance\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private ExpenseService $svc;

    private int $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs();
        $this->svc = app(ExpenseService::class);
        $this->cat = (int) DB::table('expense_categories')->where('name', 'Electricity')->value('id');
    }

    private function code(callable $fn): ?string
    {
        try {
            $fn();

            return null;
        } catch (BookingException $e) {
            return $e->errorCode;
        }
    }

    private function add(array $o = [], $user = null): int
    {
        return $this->svc->add($user ?? $this->staff(), array_merge(['category_id' => $this->cat, 'description' => 'Floodlight bill', 'amount' => 4500, 'method' => 'cash'], $o));
    }

    public function test_default_categories_exist(): void
    {
        $this->assertSame(8, DB::table('expense_categories')->count());
    }

    public function test_an_expense_is_recorded_with_who_when_and_audit(): void
    {
        $staff = $this->staff();
        $id = $this->add([], $staff);
        $e = DB::table('expenses')->find($id);
        $this->assertSame([4500, 'cash', '2026-12-02 10:00:00', $staff->id, null], [(int) $e->amount, $e->method, $e->spent_at, (int) $e->entered_by, $e->voided_at]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.add', 'subject_id' => $id, 'user_id' => $staff->id]);
    }

    public function test_validation(): void
    {
        foreach ([['amount' => 0], ['amount' => -5], ['amount' => '2.5'], ['amount' => 'x'], ['description' => '  '], ['category_id' => 9999], ['method' => 'gold'], ['date' => '2026-12-03'], ['date' => 'tomorrow']] as $bad) {
            $this->assertNotNull($this->code(fn () => $this->add($bad)), json_encode($bad));
        }
        $this->assertSame('REFERENCE_REQUIRED', $this->code(fn () => $this->add(['method' => 'bkash'])));
        $this->assertSame(0, DB::table('expenses')->count());
        $this->assertIsInt($this->add(['method' => 'bkash', 'reference' => 'TX1']));
    }

    public function test_an_earlier_day_is_recorded_at_noon_of_that_day(): void
    {
        $id = $this->add(['date' => '2026-12-01']);
        $this->assertSame('2026-12-01 12:00:00', DB::table('expenses')->find($id)->spent_at);
    }

    public function test_the_owner_voids_an_expense_without_a_pin_and_staff_needs_the_void_pin(): void
    {
        $this->setPin();
        $a = $this->add();
        $b = $this->add();
        $this->svc->void($this->owner(), $a, 'entered twice');
        $this->assertNotNull(DB::table('expenses')->find($a)->voided_at);
        $staff = $this->staff();
        $this->assertSame('PIN_INVALID', $this->code(fn () => $this->svc->void($staff, $b, 'oops')));
        $this->assertSame('PIN_INVALID', $this->code(fn () => $this->svc->void($staff, $b, 'oops', '000000')));
        $this->assertNull(DB::table('expenses')->find($b)->voided_at);
        $this->svc->void($staff, $b, 'oops', '482913');
        $this->assertNotNull(DB::table('expenses')->find($b)->voided_at);
        $this->assertSame('INVALID', $this->code(fn () => $this->svc->void($this->owner(), $b, 'again')), 'already voided');
        $this->assertSame('INVALID', $this->code(fn () => $this->svc->void($this->owner(), $this->add(), '  ')), 'a reason is needed');
        $this->assertDatabaseHas('audit_logs', ['action' => 'expense.void', 'subject_id' => $a]);
        $this->assertSame(2, DB::table('expenses')->whereNotNull('voided_at')->count(), 'rows stay: nothing is deleted');
    }

    public function test_wrong_pins_on_an_expense_void_count_towards_the_lock(): void
    {
        $this->setPin();
        $id = $this->add();
        $staff = $this->staff();
        for ($i = 0; $i < 5; $i++) {
            $this->code(fn () => $this->svc->void($staff, $id, 'x', '000000'));
        }
        $this->assertSame('PIN_LOCKED', $this->code(fn () => $this->svc->void($staff, $id, 'x', '482913')));
    }

    public function test_the_expenses_page(): void
    {
        $s = $this->staff();
        $this->actingAs($s)->get('/expenses')->assertOk()->assertSee('Add an expense')->assertSee('Electricity');
        $this->actingAs($s)->post('/expenses', ['category_id' => $this->cat, 'description' => 'Bulb', 'amount' => '250', 'method' => 'cash', 'date' => '2026-12-02'])->assertSessionHas('status');
        $this->actingAs($s)->get('/expenses?date=2026-12-02')->assertSee('Bulb')->assertSee('৳250')->assertSee('Total ৳250')->assertSee('placeholder="Void PIN"', false);
        $this->actingAs($this->owner())->get('/expenses?date=2026-12-02')->assertDontSee('placeholder="Void PIN"', false);
        $this->actingAs($s)->post('/expenses', ['category_id' => $this->cat, 'description' => 'x', 'amount' => '0', 'method' => 'cash'])->assertSessionHasErrors('booking');
        $this->actingAs($this->pos())->get('/expenses')->assertForbidden();
        $this->actingAs($this->pos())->post('/expenses', ['category_id' => $this->cat, 'description' => 'x', 'amount' => '5', 'method' => 'cash'])->assertForbidden();
    }
}
