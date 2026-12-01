<?php

namespace Tests\Feature;

use App\Exceptions\PinLockedException;
use App\Exceptions\PinNotSetException;
use App\Services\VoidPin;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R18: one separate 6-digit void PIN set by the Owner; Staff and Owner both type it; 5 wrong tries lock the person for 15 minutes. */
class VoidPinTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    private VoidPin $pin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->pin = app(VoidPin::class);
    }

    public function test_no_pin_means_no_void_until_the_owner_sets_one(): void
    {
        $this->assertFalse($this->pin->isSet());
        $this->expectException(PinNotSetException::class);
        $this->pin->verify($this->staff(), '123456');
    }

    public function test_only_the_owner_can_set_it_and_it_must_be_exactly_six_digits(): void
    {
        foreach (['12345', '1234567', 'abcdef', '12 456', ''] as $bad) {
            try {
                $this->pin->set($this->owner(), $bad);
                $this->fail("accepted {$bad}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        try {
            $this->pin->set($this->staff(), '123456');
            $this->fail('Staff set the PIN');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->pin->set($this->owner(), '123456');
        $this->assertTrue($this->pin->isSet());
    }

    public function test_the_pin_is_stored_hashed_and_never_written_to_the_audit_log(): void
    {
        $this->pin->set($this->owner(), '482913');
        $hash = $this->owner()->pin_hash;
        $this->assertNotSame('482913', $hash);
        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pin.set']);
        $this->assertStringNotContainsString('482913', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_staff_and_owner_both_use_the_same_pin_and_it_is_not_the_login_password(): void
    {
        $this->pin->set($this->owner(), '482913');
        $staff = $this->staff(['password' => '482913-password']);
        $this->assertTrue($this->pin->verify($staff, '482913'));
        $this->assertTrue($this->pin->verify($this->owner(), '482913'));
        $this->assertFalse($this->pin->verify($staff, '000000'));
        $this->assertFalse($this->pin->verify($staff, '482913-password'), 'the login password is not the PIN');
        $this->assertFalse($this->pin->verify($staff, 'not-digits'));
    }

    public function test_five_wrong_tries_lock_that_person_for_fifteen_minutes(): void
    {
        $this->pin->set($this->owner(), '482913');
        $staff = $this->staff();
        Carbon::setTestNow('2026-12-02 10:00:00');
        for ($i = 1; $i <= 4; $i++) {
            $this->assertFalse($this->pin->verify($staff, '000000'), "try {$i}");
        }
        $this->assertFalse($this->pin->verify($staff, '000000'), 'the 5th wrong try');
        $this->assertDatabaseHas('audit_logs', ['action' => 'pin.locked', 'subject_id' => $staff->id]);
        try {
            $this->pin->verify($staff, '482913');   // even the right PIN is refused while locked
            $this->fail('not locked');
        } catch (PinLockedException $e) {
            $this->assertSame('2026-12-02 10:15:00', $e->until->format('Y-m-d H:i:s'));
        }
        Carbon::setTestNow('2026-12-02 10:14:59');
        $this->expectException(PinLockedException::class);
        $this->pin->verify($staff, '482913');
    }

    public function test_the_lock_ends_after_fifteen_minutes_and_a_right_pin_works_again(): void
    {
        $this->pin->set($this->owner(), '482913');
        $staff = $this->staff();
        Carbon::setTestNow('2026-12-02 10:00:00');
        for ($i = 0; $i < 5; $i++) {
            $this->pin->verify($staff, '000000');
        }
        Carbon::setTestNow('2026-12-02 10:15:00');
        $this->assertTrue($this->pin->verify($staff, '482913'));
        $this->assertSame(0, $staff->fresh()->pin_failed_count);
        $this->assertNull($staff->fresh()->pin_locked_until);
    }

    public function test_a_right_pin_resets_the_wrong_try_counter(): void
    {
        $this->pin->set($this->owner(), '482913');
        $staff = $this->staff();
        for ($i = 0; $i < 4; $i++) {
            $this->pin->verify($staff, '000000');
        }
        $this->assertTrue($this->pin->verify($staff, '482913'));
        for ($i = 0; $i < 4; $i++) {
            $this->assertFalse($this->pin->verify($staff, '000000'));   // four more wrong tries are still not a lock
        }
        $this->assertTrue($this->pin->verify($staff, '482913'));
    }

    public function test_one_persons_lock_does_not_lock_anyone_else(): void
    {
        $this->pin->set($this->owner(), '482913');
        $a = $this->staff();
        $b = $this->staff();
        for ($i = 0; $i < 5; $i++) {
            $this->pin->verify($a, '000000');
        }
        $this->assertTrue($this->pin->verify($b, '482913'));
        $this->assertTrue($this->pin->verify($this->owner(), '482913'));
    }

    public function test_setting_a_new_pin_clears_old_locks(): void
    {
        $this->pin->set($this->owner(), '482913');
        $staff = $this->staff();
        for ($i = 0; $i < 5; $i++) {
            $this->pin->verify($staff, '000000');
        }
        $this->pin->set($this->owner(), '111222');
        $this->assertTrue($this->pin->verify($staff, '111222'));
        $this->assertFalse($this->pin->verify($staff, '482913'), 'the old PIN no longer works');
    }

    public function test_the_owner_can_set_the_pin_from_the_settings_screen(): void
    {
        $this->actingAs($this->owner())->post('/settings/pin', ['pin' => '654321', 'pin_confirmation' => '654321'])->assertSessionHas('status');
        $this->assertTrue($this->pin->verify($this->staff(), '654321'));
        $this->actingAs($this->owner())->post('/settings/pin', ['pin' => '654321', 'pin_confirmation' => '000000'])->assertSessionHasErrors('pin');
        $this->actingAs($this->owner())->post('/settings/pin', ['pin' => '65', 'pin_confirmation' => '65'])->assertSessionHasErrors('pin');
    }
}
