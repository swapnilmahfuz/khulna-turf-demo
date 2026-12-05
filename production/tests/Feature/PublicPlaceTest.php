<?php

namespace Tests\Feature;

use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R47: 7-a-side wording, the address and Google Maps button at the bottom, and the WhatsApp footage helpline on the Live page. */
class PublicPlaceTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function save(array $in)
    {
        return $this->actingAs($this->owner())->post('/settings/public', $in);
    }

    public function test_the_pitch_is_seven_a_side_everywhere(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('7-A-SIDE', $html);
        $this->assertStringContainsString('7-a-side pitch', $html);
        foreach (['/', '/feed', '/store', '/live'] as $page) {
            $p = $this->get($page)->getContent();
            $this->assertStringNotContainsString('5-A-SIDE', $p);
            $this->assertStringNotContainsString('5-a-side', $p);
        }
    }

    public function test_nothing_is_shown_until_the_owner_fills_it_in(): void
    {
        foreach (['/', '/feed', '/store', '/live'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('FIND THE TURF')->assertDontSee('Open in Google Maps')->assertDontSee('Need your match footage');
        }
    }

    public function test_the_address_and_the_map_button_show_at_the_bottom_of_every_public_page(): void
    {
        $this->save(['turf_address' => 'Road 5, Sonadanga, Khulna', 'map_link' => 'https://maps.app.goo.gl/AbCd1234', 'footage_phone' => ''])->assertSessionHas('status');
        foreach (['/', '/feed', '/store', '/live'] as $page) {
            $h = $this->get($page)->assertOk()->getContent();
            $this->assertStringContainsString('Road 5, Sonadanga, Khulna', $h, $page);
            $this->assertStringContainsString('href="https://maps.app.goo.gl/AbCd1234" target="_blank" rel="noopener noreferrer"', $h, $page);
            $this->assertLessThan(strpos($h, 'class="public-foot"'), strpos($h, 'class="pub-find"'), 'above the very last line');
            $this->assertGreaterThan(strpos($h, 'class="public-main"'), strpos($h, 'class="pub-find"'), 'after the page, at the bottom');
        }
    }

    public function test_the_address_alone_or_the_map_alone_also_works(): void
    {
        $this->save(['turf_address' => 'Khulna Turf, Boyra', 'map_link' => '', 'footage_phone' => '']);
        $h = $this->get('/')->getContent();
        $this->assertStringContainsString('Khulna Turf, Boyra', $h);
        $this->assertStringNotContainsString('Open in Google Maps', $h, 'no link, no button');
        $this->save(['turf_address' => '', 'map_link' => 'https://www.google.com/maps/place/Khulna', 'footage_phone' => '']);
        $h = $this->get('/')->getContent();
        $this->assertStringContainsString('Open in Google Maps', $h);
        $this->assertStringContainsString('FIND THE TURF', $h);
    }

    public function test_only_google_maps_links_with_https_are_accepted(): void
    {
        foreach (['http://maps.app.goo.gl/x', 'https://evil.example/maps', 'https://google.com.evil.example/x', 'javascript:alert(1)', 'https://user:pw@google.com/maps', 'maps.google.com/abc', 'https://notgoogle.com/maps'] as $bad) {
            $this->save(['turf_address' => 'A', 'map_link' => $bad, 'footage_phone' => ''])->assertSessionHasErrors('map_link');
        }
        $this->assertNull(app(Settings::class)->publicInfo()['map'], 'a refused link is not saved');
        foreach (['https://maps.app.goo.gl/AbCd', 'https://goo.gl/maps/xyz', 'https://www.google.com/maps/place/Khulna', 'https://maps.google.com/?q=Khulna', 'https://www.google.com.bd/maps/@22.8,89.5,15z'] as $good) {
            $this->save(['turf_address' => 'A', 'map_link' => $good, 'footage_phone' => ''])->assertSessionHasNoErrors();
            $this->assertSame($good, app(Settings::class)->publicInfo()['map']);
        }
    }

    public function test_the_address_is_plain_text_on_one_line_and_escaped(): void
    {
        $this->save(['turf_address' => "  Road 5 <script>alert(1)</script>\n\n  Khulna  ", 'map_link' => '', 'footage_phone' => '']);
        $h = $this->get('/')->getContent();
        $this->assertStringContainsString('Road 5 &lt;script&gt;alert(1)&lt;/script&gt; Khulna', $h);
        $this->assertStringNotContainsString('<script>alert(1)', $h);
        $this->save(['turf_address' => str_repeat('x', 201), 'map_link' => '', 'footage_phone' => ''])->assertSessionHasErrors('turf_address');
    }

    public function test_the_footage_helpline_opens_whatsapp_on_the_live_page_only(): void
    {
        $this->save(['turf_address' => '', 'map_link' => '', 'footage_phone' => '01610641540'])->assertSessionHas('status');
        $live = $this->get('/live')->assertOk()->getContent();
        $this->assertStringContainsString('Need your match footage?', $live);
        $this->assertStringContainsString('Helpline: <b>01610641540</b>', $live);
        $this->assertStringContainsString('href="https://wa.me/8801610641540?text=', $live);
        $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $live);
        foreach (['/', '/feed', '/store'] as $other) {
            $this->get($other)->assertOk()->assertDontSee('Need your match footage');
        }
    }

    public function test_phone_numbers_become_the_international_form_whatsapp_needs(): void
    {
        $this->assertSame('8801610641540', Settings::whatsappNumber('01610641540'));
        $this->assertSame('8801610641540', Settings::whatsappNumber('+880 1610-641540'));
        $this->assertSame('8801610641540', Settings::whatsappNumber('008801610641540'));
        $this->assertSame('8801610641540', Settings::whatsappNumber('1610641540'));
        $this->assertSame('447911123456', Settings::whatsappNumber('+44 7911 123456'));
        $this->assertNull(Settings::whatsappNumber('12345'));
        $this->assertNull(Settings::whatsappNumber('call me'));
        $this->assertNull(Settings::whatsappNumber(str_repeat('9', 16)));
        $this->save(['turf_address' => '', 'map_link' => '', 'footage_phone' => 'call me'])->assertSessionHasErrors('footage_phone');
        $this->assertNull(app(Settings::class)->publicInfo()['footage']);
    }

    public function test_the_owner_can_remove_everything_again_and_nobody_else_can_change_it(): void
    {
        $this->save(['turf_address' => 'Somewhere', 'map_link' => 'https://maps.app.goo.gl/x', 'footage_phone' => '01610641540']);
        $this->save(['turf_address' => '', 'map_link' => '', 'footage_phone' => ''])->assertSessionHas('status');
        $this->get('/live')->assertDontSee('Need your match footage');
        $this->get('/')->assertDontSee('FIND THE TURF');
        $this->actingAs($this->staff())->post('/settings/public', ['turf_address' => 'X'])->assertForbidden();
        $this->actingAs($this->pos())->post('/settings/public', ['turf_address' => 'X'])->assertForbidden();
        auth()->logout();
        $this->post('/settings/public', ['turf_address' => 'X'])->assertRedirect('/login');
        $this->assertDatabaseHas('audit_logs', ['action' => 'setting.change']);
    }

    public function test_the_settings_page_has_the_new_card(): void
    {
        $this->actingAs($this->owner())->get('/settings')->assertOk()->assertSee('Public site: address, map and footage helpline')->assertSee('Google Maps link')->assertSee('Footage helpline (WhatsApp number)');
    }
}
