<?php

namespace Tests\Feature;

use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** R44: the Owner's cloud message on the public Slots page (up to 20 characters, can be switched off) and the hero field. */
class OfferCloudTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function save(array $in)
    {
        return $this->actingAs($this->owner())->post('/settings/offer', $in);
    }

    public function test_there_is_no_cloud_until_the_owner_turns_it_on(): void
    {
        $this->get('/')->assertOk()->assertDontSee('class="pub-cloud"', false);
        $this->assertNull(app(Settings::class)->offer());
    }

    public function test_the_owner_turns_it_on_and_it_shows_on_the_public_slots_page_only(): void
    {
        $this->save(['offer_enabled' => '1', 'offer_text' => 'Cup entry open'])->assertSessionHas('status');
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="pub-cloud"', $html);
        $this->assertStringContainsString('Cup entry open', $html);
        $this->assertStringContainsString('class="cloudtxt s3"', $html, '14 characters: the smaller size, so it fits the cloud');
        $this->save(['offer_enabled' => '1', 'offer_text' => 'Eid offer']);
        $this->assertStringContainsString('class="cloudtxt s2"', $this->get('/')->getContent(), '9 characters: the medium size');
        $this->save(['offer_enabled' => '1', 'offer_text' => 'Cup!']);
        $this->assertStringContainsString('class="cloudtxt s1"', $this->get('/')->getContent(), '4 characters: the big size');
        foreach (['/feed', '/store', '/live'] as $other) {
            $this->get($other)->assertOk()->assertDontSee('pub-cloud', false);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'setting.change']);
    }

    public function test_at_most_20_characters_and_a_longer_message_saves_nothing(): void
    {
        $this->save(['offer_enabled' => '1', 'offer_text' => '12345678901234567890'])->assertSessionHasNoErrors();
        $this->assertSame('12345678901234567890', app(Settings::class)->offer());
        $this->save(['offer_enabled' => '1', 'offer_text' => '123456789012345678901'])->assertSessionHasErrors('offer_text');
        $this->assertSame('12345678901234567890', app(Settings::class)->offer(), 'the refused message changed nothing');
        $this->assertStringContainsString('cloudtxt s3', $this->get('/')->getContent(), 'a long message gets the small size');
    }

    public function test_characters_are_counted_not_bytes_so_bangla_and_symbols_work(): void
    {
        $bn = 'টুর্নামেন্ট শুরু';   // 16 characters, many more bytes
        $this->assertLessThanOrEqual(20, mb_strlen($bn));
        $this->save(['offer_enabled' => '1', 'offer_text' => $bn])->assertSessionHasNoErrors();
        $this->assertStringContainsString($bn, $this->get('/')->getContent());
        $twenty = str_repeat('ক', 20);
        $this->save(['offer_enabled' => '1', 'offer_text' => $twenty])->assertSessionHasNoErrors();
        $this->assertSame($twenty, app(Settings::class)->offer());
        $this->save(['offer_enabled' => '1', 'offer_text' => str_repeat('ক', 21)])->assertSessionHasErrors('offer_text');
    }

    public function test_the_owner_can_switch_it_off_and_the_text_is_remembered(): void
    {
        $this->save(['offer_enabled' => '1', 'offer_text' => 'Eid offer']);
        $this->save(['offer_text' => 'Eid offer'])->assertSessionHas('status');   // the box is not ticked: off
        $this->get('/')->assertDontSee('pub-cloud', false);
        $this->assertNull(app(Settings::class)->offer());
        $this->actingAs($this->owner())->get('/settings')->assertOk()->assertSee('Eid offer')->assertSee('Cloud message on the public site');
        $this->save(['offer_enabled' => '1', 'offer_text' => 'Eid offer']);
        $this->get('/')->assertSee('Eid offer');
    }

    public function test_turning_it_on_with_no_message_is_refused(): void
    {
        $this->save(['offer_enabled' => '1', 'offer_text' => '   '])->assertSessionHasErrors('offer_text');
        $this->assertNull(app(Settings::class)->offer());
        $this->assertFalse((bool) app(Settings::class)->get('offer_enabled'));
    }

    public function test_the_message_is_plain_text_one_line_and_cleaned(): void
    {
        $this->save(['offer_enabled' => '1', 'offer_text' => "  Win   <b>big</b>\t"]);
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('Win &lt;b&gt;big', $html);
        $this->assertStringNotContainsString('<b>big</b>', $html);
        $this->assertSame('Win <b>big</b>', app(Settings::class)->offer());
        $this->assertSame('a b c', Settings::cleanOffer("a\n\n b\u{0007}  c"));
        $this->assertSame(20, mb_strlen(Settings::cleanOffer(str_repeat('x', 50))));
    }

    public function test_only_people_who_may_change_settings_can_set_it(): void
    {
        $this->actingAs($this->staff())->post('/settings/offer', ['offer_enabled' => '1', 'offer_text' => 'Hi'])->assertForbidden();
        $this->actingAs($this->pos())->post('/settings/offer', ['offer_enabled' => '1', 'offer_text' => 'Hi'])->assertForbidden();
        $this->assertNull(app(Settings::class)->offer());
        auth()->logout();
        $this->post('/settings/offer', ['offer_enabled' => '1', 'offer_text' => 'Hi'])->assertRedirect('/login');
    }

    public function test_the_hero_has_both_stories_the_scripts_and_calm_motion_rules(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['id="scF"', 'id="scC"', 'class="tr trOut"', 'class="tr trIn"', 'id="fb"', 'js/hero.js', 'TAP THE PITCH', 'class="bat"', 'class="cpos"', 'class="fpos"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringNotContainsString('pub-ballwrap', $html, 'the old dropping ball is gone');
        $this->assertSame(3, substr_count($html, 'class="fm"'), 'the football-only lines (inner lines, their moving light, centre spot) can be faded out for cricket');
        foreach (['class="ropebase"', 'tr trRope'] as $n) {
            $this->assertStringContainsString($n, $html, 'the cricket boundary circle: '.$n);
        }
        $this->assertSame(2, substr_count($html, 'class="pub-light '), 'two floodlights');
        $this->assertSame(2, preg_match_all('#<div class="pub-lamp">(.*?)</div>#s', $html, $lamps));
        foreach ($lamps[1] as $lamp) {
            $this->assertSame(6, substr_count($lamp, '<i></i>'), 'six bulbs on each lamp');
        }
        $css = file_get_contents(public_path('css/public.css'));
        $this->assertStringContainsString('@media (prefers-reduced-motion:no-preference){', $css);
        $this->assertStringContainsString('.pub-stage[data-scene="cricket"] .pub-pitch .fm{opacity:0}', $css);
        foreach (['@keyframes beamOn', '@keyframes beamLive', '@keyframes bulbBlink', '@keyframes bloom'] as $k) {
            $this->assertStringContainsString($k, $css, $k);
        }
        $this->assertStringNotContainsString('http', preg_replace('#https?://www\.w3\.org#', '', $css), 'no outside address in the public style sheet');
        $js = file_get_contents(public_path('js/hero.js'));
        $this->assertStringContainsString('prefers-reduced-motion', $js, 'people who ask for less motion get none');
        $this->assertStringContainsString('visibilitychange', $js, 'it pauses when the tab is hidden');
        $this->assertDoesNotMatchRegularExpression('#https?://#', $js);
    }
}
