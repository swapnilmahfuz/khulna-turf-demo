<?php

namespace Tests\Feature;

use App\Mail\RegisterMail;
use App\Services\Reports\RegisterEmail;
use App\Services\Reports\RegisterExport;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The Owner's daily Excel register by email (R55). */
class RegisterEmailTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['mail.default' => 'smtp']);   // pretend the hosting mail is set up; Mail::fake() catches everything
        Mail::fake();
        app(Settings::class)->set('register_email', 'owner@example.com');
    }

    private function mail(): RegisterEmail
    {
        return app(RegisterEmail::class);
    }

    private function seedData(): void
    {
        $this->nowIs('2026-12-02 10:00:00');
        $b = $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $this->bookSlot($this->staff(), '2026-12-02', 13, 300);
    }

    public function test_the_workbook_is_a_valid_xlsx_with_every_sheet_and_the_right_numbers(): void
    {
        $this->seedData();
        $bin = app(RegisterExport::class)->build();
        $path = tempnam(sys_get_temp_dir(), 'kt').'.xlsx';
        file_put_contents($path, $bin);
        $this->assertSame('PK', substr($bin, 0, 2));
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'a real zip');
        foreach (['[Content_Types].xml', 'xl/workbook.xml', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'] as $f) {
            $this->assertNotFalse($zip->locateName($f), $f);
        }
        $names = [];
        preg_match_all('/<sheet name="([^"]+)"/', (string) $zip->getFromName('xl/workbook.xml'), $m);
        $names = $m[1];
        $this->assertSame(['Summary', 'Daily summary', 'Bookings', 'Payments', 'Refunds and voids', 'Reserved slots', 'Shop sales', 'Expenses', 'Cash counts', 'Cash in-out'], $names);
        // every part is well-formed XML
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $xml = $zip->getFromIndex($i);
            $this->assertNotFalse(simplexml_load_string($xml), $zip->getNameIndex($i).' is not valid XML');
        }
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet3.xml');       // Bookings
        $this->assertStringContainsString('KT-', $sheet);
        $this->assertStringContainsString('<pane ySplit="1"', $sheet, 'the header row is frozen');
        $this->assertStringContainsString('<autoFilter', $sheet);
        $this->assertStringContainsString('<v>2600</v>', $sheet);               // the total is a number, not text
        $zip->close();
        unlink($path);
    }

    public function test_it_is_sent_once_a_day_after_12_10_am_with_the_excel_attached(): void
    {
        $this->nowIs('2026-12-03 00:05:00');
        $this->assertSame('skipped', $this->mail()->tick(), 'before 12:10 am');
        Mail::assertNothingSent();
        $this->nowIs('2026-12-03 00:10:30');
        $this->assertSame('sent', $this->mail()->tick());
        Mail::assertSent(RegisterMail::class, function (RegisterMail $m) {
            return $m->hasTo('owner@example.com') && str_ends_with($m->fileName, '.xlsx') && str_starts_with($m->file, 'PK') && str_contains($m->envelope()->subject, 'Khulna Turf register');
        });
        $this->assertSame('2026-12-03', app(Settings::class)->get('register_last_sent'));
        $this->nowIs('2026-12-03 09:00:00');
        $this->assertSame('skipped', $this->mail()->tick(), 'only one a day');
        Mail::assertSentCount(1);
        $this->nowIs('2026-12-04 00:11:00');
        $this->assertSame('sent', $this->mail()->tick(), 'the next day again');
        Mail::assertSentCount(2);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'register.email_sent')->count());
    }

    public function test_when_the_cron_was_down_it_catches_up_and_a_failure_is_retried_later_and_shown(): void
    {
        $this->nowIs('2026-12-03 06:00:00');                 // the first run is hours late
        $this->assertSame('sent', $this->mail()->tick());
        // a failing mail: retried only after 30 minutes, error kept for the Owner
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP says no'));
        $this->nowIs('2026-12-04 00:20:00');
        $this->assertSame('failed', $this->mail()->tick());
        $this->assertStringContainsString('SMTP says no', (string) app(Settings::class)->get('register_last_error'));
        $this->nowIs('2026-12-04 00:30:00');
        $this->assertSame('skipped', $this->mail()->tick(), 'not again at once');
        $this->assertSame('2026-12-03', app(Settings::class)->get('register_last_sent'), 'not marked as sent');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'register.email_failed')->count());
    }

    public function test_it_can_be_switched_off_has_no_address_or_no_hosting_mail_and_says_why(): void
    {
        $this->nowIs('2026-12-03 01:00:00');
        app(Settings::class)->set('register_enabled', false);
        $this->assertSame('skipped', $this->mail()->tick());
        app(Settings::class)->set('register_enabled', true);
        app(Settings::class)->set('register_email', '');
        $this->assertNull($this->mail()->recipient(), 'the Owner login is not an email in the tests');
        $this->assertSame('failed', $this->mail()->tick());
        $this->assertStringContainsString('no email address', strtolower((string) app(Settings::class)->get('register_last_error')));
        app(Settings::class)->set('register_email', 'owner@example.com');
        config(['mail.default' => 'log']);
        $this->nowIs('2026-12-03 02:00:00');
        $this->assertSame('failed', $this->mail()->tick());
        $this->assertStringContainsString('MAIL_MAILER', (string) app(Settings::class)->get('register_last_error'));
        Mail::assertNothingSent();
    }

    public function test_the_owner_sets_the_address_and_presses_send_now_and_nobody_else_can(): void
    {
        $o = $this->owner();
        $this->actingAs($o)->get('/settings')->assertOk()->assertSee('Daily Excel register by email')->assertSee('Email me the register now');
        $this->actingAs($o)->post('/settings/register', ['register_email' => 'Boss@Example.com', 'register_enabled' => '1'])->assertSessionHas('status');
        $this->assertSame('boss@example.com', app(Settings::class)->get('register_email'));
        $this->actingAs($o)->post('/settings/register', ['register_email' => 'not an email'])->assertSessionHasErrors('register_email');
        $this->actingAs($o)->post('/settings/register/send')->assertSessionHas('status');
        Mail::assertSent(RegisterMail::class, fn ($m) => $m->hasTo('boss@example.com'));
        $this->actingAs($this->staff())->post('/settings/register/send')->assertForbidden();
        $this->actingAs($this->staff())->post('/settings/register', ['register_email' => 'x@example.com'])->assertForbidden();
    }
}
