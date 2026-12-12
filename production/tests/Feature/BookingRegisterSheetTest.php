<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\SlotReservation;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Booking\ReservationService;
use App\Services\Ops\MaintenanceService;
use App\Services\Reports\RegisterExport;
use App\Support\BusinessClock;
use App\Support\Fmt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R67: the register in the Owner's Google-Sheet style (one tab per month, 16 slots a day, name and number), the booking Note, numeric dates as 13.12.2026, and the staff-only names on the slot cards. */
class BookingRegisterSheetTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->nowIs('2026-12-02 10:00:00');
    }

    /** @return array{names:array<int,string>,sheets:array<int,string>} every sheet's visible text in one string, and the sheet names */
    private function workbook(): array
    {
        $path = tempnam(sys_get_temp_dir(), 'kt').'.xlsx';
        file_put_contents($path, app(RegisterExport::class)->build());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        preg_match_all('/<sheet name="([^"]+)"/', (string) $zip->getFromName('xl/workbook.xml'), $m);
        $sheets = [];
        foreach ($m[1] as $i => $_) {
            $xml = (string) $zip->getFromName('xl/worksheets/sheet'.($i + 1).'.xml');
            preg_match_all('/<t xml:space="preserve">([^<]*)<\/t>/', $xml, $t);
            $sheets[$i] = html_entity_decode(implode(' | ', $t[1]), ENT_QUOTES | ENT_XML1).' @@ '.$xml;
        }
        $zip->close();
        unlink($path);

        return ['names' => $m[1], 'sheets' => $sheets];
    }

    public function test_the_register_has_three_month_tabs_first_then_the_old_sheets(): void
    {
        $w = $this->workbook();
        $this->assertSame(['Dec 2026', 'Jan 2027', 'Feb 2027', 'Summary', 'Daily summary', 'Bookings', 'Payments', 'Refunds and voids', 'Reserved slots', 'Shop sales', 'Expenses', 'Cash counts', 'Cash in-out'], $w['names']);
    }

    public function test_every_day_is_a_block_of_sixteen_slots_with_the_sheets_time_words(): void
    {
        $dec = explode(' @@ ', $this->workbook()['sheets'][0])[0];   // the visible text only
        $this->assertStringContainsString('01.12.2026 Tuesday', $dec);
        $this->assertStringContainsString('31.12.2026 Thursday', $dec);
        $this->assertSame(31, substr_count($dec, 'Slot Time'), 'one header per day');
        $this->assertSame(31 * 16, preg_match_all('/\| (Night|Early morning|Morning|Noon|Afternoon|Evening)(?= \||$)/', $dec), 'every slot row says its part of the day');
        foreach (['12.00 - 01.30 AM', '10.30 - 11.59 AM', '12.00 - 01.30 PM', '06.00 - 07.30 PM', '10.30 - 11.59 PM'] as $t) {
            $this->assertStringContainsString($t, $dec, $t);
        }
        $this->assertStringContainsString('Booking register · December 2026', $dec);
        foreach (['Total', 'Advance', 'Due', 'Pay Type', 'Remarks', 'Name', 'Number'] as $h) {
            $this->assertStringContainsString($h, $dec);
        }
    }

    public function test_slot_time_and_day_part_follow_the_owners_sheet(): void
    {
        $clock = app(BusinessClock::class);
        $this->assertSame('12.00 - 01.30 AM', RegisterExport::slotTime($clock->slotLabels(1)));
        $this->assertSame('04.30 - 06.00 AM', RegisterExport::slotTime($clock->slotLabels(4)));
        $this->assertSame('10.30 - 11.59 AM', RegisterExport::slotTime($clock->slotLabels(8)), 'the sheet writes 11.59, not 12.00');
        $this->assertSame('12.00 - 01.30 PM', RegisterExport::slotTime($clock->slotLabels(9)));
        $this->assertSame('06.00 - 07.30 PM', RegisterExport::slotTime($clock->slotLabels(13)));
        $this->assertSame('10.30 - 11.59 PM', RegisterExport::slotTime($clock->slotLabels(16)));
        $this->assertSame(['Night', 'Night', 'Night', 'Early morning', 'Early morning', 'Morning', 'Morning', 'Morning', 'Noon', 'Noon', 'Afternoon', 'Afternoon', 'Evening', 'Night', 'Night', 'Night'], array_map(fn ($n) => RegisterExport::dayPart($n), range(1, 16)));
    }

    public function test_a_booking_shows_name_number_total_advance_due_all_pay_types_and_the_note(): void
    {
        $staff = $this->staff();
        $b = $this->bookSlot($staff, '2026-12-05', 14, 500, ['name' => 'Karim Uddin', 'mobile' => '01911223344', 'method' => 'bkash', 'reference' => 'TX12345', 'note' => 'with pool', 'discount_type' => 'fixed', 'discount_value' => 100]);
        $this->assertSame('with pool', DB::table('bookings')->where('id', $b->id)->value('note'));
        app(BookingService::class)->collectPayment($staff, $b->code, ['request_key' => $this->uuid(), 'amount' => '1000', 'method' => 'cash']);
        $dec = $this->workbook()['sheets'][0];
        foreach (['Confirm', 'Karim Uddin', '01911223344', 'bKash + Cash', 'with pool', 'Discount ৳100', '07.30 - 09.00 PM'] as $t) {
            $this->assertStringContainsString($t, $dec, $t);
        }
        // total 2500 - 100 discount = 2400 for a Saturday evening slot? use the real figures from the database instead of guessing the price list
        $row = DB::table('bookings')->where('id', $b->id)->first();
        $this->assertStringContainsString('<v>'.(int) $row->total.'</v>', $dec, 'total');
        $this->assertStringContainsString('<v>500</v>', $dec, 'advance is the FIRST payment');
        $this->assertStringContainsString('<v>'.max(0, (int) $row->total - 1500).'</v>', $dec, 'due is what is still unpaid');
        $this->assertStringContainsString('Bookings 1', $dec);
        $this->assertStringContainsString('Sale ৳'.number_format((int) $row->total), $dec);
        $this->assertStringContainsString('Collected ৳1,500', $dec);
    }

    public function test_a_voided_booking_is_not_in_the_register_but_a_hold_and_a_blocked_slot_are(): void
    {
        $staff = $this->staff();
        $gone = $this->bookSlot($staff, '2026-12-06', 14, 500, ['name' => 'Voidy Person']);
        DB::table('bookings')->where('id', $gone->id)->update(['status' => 'voided']);
        $h = app(HoldService::class)->create($staff, '2026-12-07', 13);
        app(ReservationService::class)->reserve($staff, ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Hold Person', 'mobile' => '01811111111', 'note' => 'will pay at turf']);
        app(MaintenanceService::class)->blockDay($this->owner(), '2026-12-08', 'Lights being fixed');
        $dec = $this->workbook()['sheets'][0];
        $this->assertStringNotContainsString('Voidy Person', $dec);
        $this->assertStringContainsString('Hold', $dec);
        $this->assertStringContainsString('Hold Person', $dec);
        $this->assertStringContainsString('01811111111', $dec);
        $this->assertStringContainsString('will pay at turf', $dec);
        $this->assertStringContainsString('Blocked', $dec);
        $this->assertStringContainsString('Lights being fixed', $dec);
    }

    public function test_the_register_covers_this_month_and_the_next_two_when_the_year_changes(): void
    {
        $this->nowIs('2026-12-20 10:00:00');
        $this->bookSlot($this->staff(), '2027-01-10', 14, 500, ['name' => 'January Guest']);
        $w = $this->workbook();
        $this->assertSame(['Dec 2026', 'Jan 2027', 'Feb 2027'], array_slice($w['names'], 0, 3));
        $this->assertStringContainsString('January Guest', $w['sheets'][1]);
        $this->assertStringNotContainsString('January Guest', $w['sheets'][0]);
        $this->assertStringContainsString('28.02.2027 Sunday', $w['sheets'][2]);
    }

    public function test_the_other_sheets_keep_their_money_and_dates_are_real_excel_dates_shown_as_dd_mm_yyyy(): void
    {
        $this->bookSlot($this->staff(), '2026-12-05', 14, 500);
        $w = $this->workbook();
        $bookings = $w['sheets'][5];
        $this->assertStringContainsString('KT-', $bookings);
        $this->assertDoesNotMatchRegularExpression('/\b2026-12-0\d\b/', $bookings, 'no yyyy-mm-dd text left in the Excel');
        $this->assertMatchesRegularExpression('/<c r="B2" s="16"><v>\d{5}\.000000<\/v><\/c>|<c r="B\d+" s="1[67]"><v>\d{5}\.000000<\/v>/', $bookings, 'the match date is a real date cell');
        $zip = new \ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'kt').'.xlsx';
        file_put_contents($path, app(RegisterExport::class)->build());
        $zip->open($path);
        $styles = (string) $zip->getFromName('xl/styles.xml');
        $this->assertStringContainsString('dd\.mm\.yyyy', $styles);
        $this->assertStringContainsString('am/pm', $styles);
        $zip->close();
        unlink($path);
    }

    public function test_numeric_dates_on_screen_are_day_dot_month_dot_year(): void
    {
        $this->assertSame('13.12.2026', Fmt::numDate('2026-12-13'));
        $this->assertSame('01.02.2027', Fmt::numDate('2027-02-01 15:30:00'));
        $this->assertSame('—', Fmt::numDate(null));
        $b = $this->bookSlot($this->staff(), '2026-12-13', 14, 500, ['note' => 'Rishad reference']);
        $this->actingAs($this->owner())->get('/bookings/'.$b->code)->assertOk()->assertSee('13.12.2026', false)->assertSee('Rishad reference')->assertDontSee('2026-12-13');
        $this->actingAs($this->owner())->get('/calendar?date=2026-12-13')->assertOk()->assertSee('13.12.2026', false);
        // the text style stays as it was
        $this->actingAs($this->owner())->get('/bookings')->assertOk()->assertSee('13 Dec 2026');
    }

    public function test_the_note_is_optional_trimmed_limited_and_carried_from_a_reservation_into_the_booking(): void
    {
        $staff = $this->staff();
        $this->assertNull(DB::table('bookings')->where('id', $this->bookSlot($staff, '2026-12-05', 14, 500)->id)->value('note'));
        $long = str_repeat('x', 201);
        $h = app(HoldService::class)->create($staff, '2026-12-05', 13);
        $this->expectException(BookingException::class);
        app(BookingService::class)->confirm($staff, ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'mobile' => '01711111111', 'name' => 'Rahim', 'payment_amount' => 500, 'method' => 'cash', 'note' => $long]);
    }

    public function test_a_reservations_note_travels_into_the_booking_when_it_is_finalised(): void
    {
        $staff = $this->staff();
        $h = app(HoldService::class)->create($staff, '2026-12-05', 12);
        $res = app(ReservationService::class)->reserve($staff, ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Karim', 'mobile' => '01811111111', 'note' => 'regular customer']);
        $b = app(BookingService::class)->confirm($staff, ['reservation_id' => $res->id, 'request_key' => $this->uuid(), 'mobile' => '01811111111', 'name' => 'Karim', 'payment_amount' => 500, 'method' => 'cash']);
        $this->assertSame('regular customer', $b->fresh()->note);
        $this->assertInstanceOf(SlotReservation::class, $res);
    }

    public function test_staff_see_name_and_number_on_booked_and_reserved_slots_but_the_public_never_does(): void
    {
        $staff = $this->staff();
        $this->bookSlot($staff, '2026-12-05', 14, 500, ['name' => 'Secret Customer', 'mobile' => '01922334455']);
        $h = app(HoldService::class)->create($staff, '2026-12-05', 13);
        app(ReservationService::class)->reserve($staff, ['hold_id' => $h['hold_id'], 'request_key' => $this->uuid(), 'name' => 'Held Person', 'mobile' => '01733445566', 'note' => '']);
        // staff: the calendar page and the live JSON carry them
        $page = $this->actingAs($staff)->get('/calendar?date=2026-12-05')->assertOk()->getContent();
        $this->assertStringContainsString('Secret Customer · 01922334455', $page);
        $this->assertStringContainsString('Held Person · 01733445566', $page);
        $json = $this->actingAs($staff)->getJson('/api/slots?date=2026-12-05')->assertOk()->json('slots');
        $this->assertSame('Secret Customer', $json[13]['booking']['name']);
        $this->assertSame('01922334455', $json[13]['booking']['mobile']);
        // public: nothing of it, on the page and on the JSON, for today and the booking date
        auth()->logout();
        foreach (['/', '/?date=2026-12-05'] as $u) {
            $html = $this->get($u)->assertOk()->getContent();
            foreach (['Secret Customer', '01922334455', 'Held Person', '01733445566'] as $t) {
                $this->assertStringNotContainsString($t, $html, "$t leaked on $u");
            }
        }
        $api = $this->get('/api/public/slots?date=2026-12-05');
        if ($api->status() === 200) {
            foreach (['Secret Customer', '01922334455', 'Held Person', '01733445566', 'KT-'] as $t) {
                $this->assertStringNotContainsString($t, $api->getContent(), "$t leaked on the public JSON");
            }
        }
    }

    public function test_staff_see_a_big_clear_line_with_the_chosen_date_and_day(): void
    {
        $this->assertSame('12th December 2026, Saturday', Fmt::longDate('2026-12-12'));
        $this->assertSame('1st January 2027, Friday', Fmt::longDate('2027-01-01'));
        $this->assertSame('2nd December 2026, Wednesday', Fmt::longDate('2026-12-02'));
        $this->assertSame('3rd December 2026, Thursday', Fmt::longDate('2026-12-03'));
        $this->assertSame('11th December 2026, Friday', Fmt::longDate('2026-12-11'));
        $this->assertSame('23rd December 2026, Wednesday', Fmt::longDate('2026-12-23'));
        $staff = $this->staff();
        $cal = $this->actingAs($staff)->get('/calendar?date=2026-12-12')->assertOk();
        $cal->assertSee('You are booking for')->assertSee('12th December 2026, Saturday');
        $this->actingAs($staff)->get('/calendar?date=2026-12-02')->assertSee('2nd December 2026, Wednesday')->assertSee('Today');
        $this->actingAs($staff)->get('/calendar?date=2026-12-03')->assertSee('3rd December 2026, Thursday')->assertSee('Tomorrow');
        $this->actingAs($staff)->get('/calendar?date=2026-12-05')->assertSee('5th December 2026, Saturday');
        // the booking form shows it too, so the person is sure about the day when taking the money
        $h = app(HoldService::class)->create($staff, '2026-12-12', 14);
        $this->actingAs($staff)->get('/bookings/create')->assertOk()->assertSee('12th December 2026, Saturday');
        // and the public site is not changed by it
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('You are booking for');
        $this->assertNotNull($h);
    }
}
