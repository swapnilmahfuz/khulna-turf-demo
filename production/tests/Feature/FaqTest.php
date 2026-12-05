<?php

namespace Tests\Feature;

use App\Services\Settings;
use App\Support\Faq;
use App\Support\FaqBangla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\Fixtures;
use Tests\TestCase;

/** The Help page and the "Ask" box in the phone menu: right answers, only for what a person may do. */
class FaqTest extends TestCase
{
    use Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function ids(array $items): array
    {
        return array_column($items, 'id');
    }

    public function test_only_logged_in_people_can_open_help(): void
    {
        $this->get('/help')->assertRedirect('/login');
        $this->get('/help/faq.json')->assertRedirect('/login');
        foreach ([$this->owner(), $this->staff(), $this->pos()] as $u) {
            $this->actingAs($u)->get('/help')->assertOk()->assertSee('Help')->assertSee('id="help-q"', false);
            $this->actingAs($u)->get('/help/faq.json')->assertOk()->assertJsonStructure(['items' => [['id', 'topic', 'q', 'a', 'k']]]);
        }
    }

    public function test_every_question_is_complete_and_the_ids_are_unique(): void
    {
        $all = Faq::all();
        $this->assertGreaterThanOrEqual(30, count($all));
        $ids = array_column($all, 1);
        $this->assertSame($ids, array_values(array_unique($ids)), 'ids must be unique');
        foreach ($all as [$need, $id, $topic, $q, $a, $k]) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]+$/', $id);
            $this->assertNotSame('', trim($topic.$q.$a.$k), $id);
            $this->assertMatchesRegularExpression('/[?.]$/', $q, "$id: the question ends with ? or .");
            $this->assertLessThanOrEqual(520, mb_strlen($a), "$id: keep answers short");
            $this->assertStringNotContainsString('  ', $a, "$id");
            $this->assertNotSame('', trim($k), "$id has search words");
        }
    }

    public function test_every_question_has_a_bangla_version_and_the_page_has_the_language_button(): void
    {
        $bn = FaqBangla::all();
        $ids = array_column(Faq::all(), 1);
        $this->assertSame([], array_diff($ids, array_keys($bn)), 'a Bangla question for every English one');
        $this->assertSame([], array_diff(array_keys($bn), $ids), 'no Bangla text without an English question');
        foreach (Faq::all() as [, $id, $topic]) {
            $this->assertArrayHasKey($topic, FaqBangla::TOPICS, "$id: topic has a Bangla name");
            $this->assertMatchesRegularExpression('/[ঀ-৿]/u', $bn[$id]['q'].$bn[$id]['a'], $id);
            $this->assertMatchesRegularExpression('/[?।]$/u', $bn[$id]['a'] === '' ? '?' : $bn[$id]['q'].'?', $id);
        }
        $this->actingAs($this->owner())->get('/help')->assertOk()->assertSee('data-lang-set="bn"', false)->assertSee('data-lang-set="en"', false)
            ->assertSee($bn['void']['q'])->assertSee(Faq::all()[7][3]);
        $this->actingAs($this->owner())->get('/help/faq.json')->assertJsonPath('items.0.q_bn', $bn['book']['q']);
    }

    public function test_the_owner_sees_everything_staff_less_and_the_shop_operator_only_the_shop(): void
    {
        $owner = $this->ids(Faq::for($this->owner()));
        $staff = $this->ids(Faq::for($this->staff()));
        $pos = $this->ids(Faq::for($this->pos()));
        $this->assertCount(count(Faq::all()), $owner, 'the Owner may ask everything');
        foreach (['prices', 'maintenance', 'feed', 'cloud', 'setpin', 'staffadd', 'health', 'refunddue'] as $ownerOnly) {
            $this->assertContains($ownerOnly, $owner);
            $this->assertNotContains($ownerOnly, $staff, "$ownerOnly is not for Staff");
            $this->assertNotContains($ownerOnly, $pos);
        }
        foreach (['book', 'void', 'refund', 'collect', 'receipt', 'qr', 'shop', 'cash', 'expense', 'report', 'online'] as $day) {
            $this->assertContains($day, $staff, "$day is for Staff");
        }
        foreach (['book', 'void', 'cash', 'prices', 'qr', 'online', 'report'] as $no) {
            $this->assertNotContains($no, $pos, "$no is not for the shop operator");
        }
        foreach (['shop', 'twice', 'photo', 'menu', 'broken'] as $yes) {
            $this->assertContains($yes, $pos, "$yes is for the shop operator");
        }
    }

    public function test_answers_use_the_real_settings_so_they_never_go_stale(): void
    {
        $s = app(Settings::class);
        $s->set('hold_minutes', 9);
        $s->set('staff_advance_days', 45);
        $s->set('cash_tolerance', 250);
        $s->set('online_min_advance', 700);
        $by = fn (array $items) => array_column($items, 'a', 'id');
        $a = $by(Faq::for($this->owner()));
        $this->assertStringContainsString('held for you for 9 minutes', $a['book']);
        $this->assertStringContainsString('after 9 minutes', $a['hold']);
        $this->assertStringContainsString('up to 45 days ahead', $a['aheaddays']);
        $this->assertStringContainsString('Within ৳250 is Tolerance, more than ৳250 is Mismatch', $a['cash']);
        $this->assertStringContainsString('at least ৳700', $a['online']);
        $this->assertStringContainsString((int) config('feed.story_hours').' hours', $a['feed']);
        $this->assertStringContainsString((int) config('feed.news_days').' days', $a['feed']);
        $this->assertStringContainsString('up to '.Settings::OFFER_MAX.' characters', $a['cloud']);
    }

    public function test_the_rules_in_the_answers_match_the_locked_decisions(): void
    {
        $a = array_column(Faq::for($this->owner()), 'a', 'id');
        $this->assertStringContainsString('only at the moment of the void, once', $a['refund']);
        $this->assertStringContainsString('no later refund', $a['refund']);
        $this->assertStringContainsString('separate 6-digit number', $a['pin']);
        $this->assertStringContainsString('Only the Owner', $a['pin']);
        $this->assertStringContainsString('never take more than the amount due', $a['collect']);
        $this->assertStringContainsString('12:00 am to 12:00 am', $a['day']);
        $this->assertStringContainsString('16 slots of 90 minutes', $a['day']);
        $this->assertStringNotContainsString('24:00', $a['day'], 'the people here read am and pm');
        $this->assertStringContainsString('only sees the code, date, slot and status', $a['qr']);
        $this->assertStringContainsString('Only the Owner can mark it paid', $a['refunddue']);
        $this->assertStringContainsString('new bookings only', $a['prices']);
        $this->assertStringContainsString('15 minutes', $a['prices']);
        $this->assertStringContainsString('never touched', $a['maintenance']);
    }

    public function test_the_phone_menu_has_the_ask_box_and_the_help_page_is_in_the_menu(): void
    {
        $html = $this->actingAs($this->staff())->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('id="faq-q"', $html);
        $this->assertStringContainsString('id="faq-res"', $html);
        $this->assertStringContainsString('id="sheet-menu"', $html);
        $this->assertStringContainsString('js/help.js', $html);
        $this->assertStringContainsString(route('help.json'), $html);
        $this->assertStringContainsString('Help &amp; FAQ', $html, 'a Help link in the sidebar and the phone menu');
    }

    public function test_the_help_page_lists_the_persons_questions_grouped_and_escaped(): void
    {
        $html = $this->actingAs($this->staff())->get('/help')->assertOk()->getContent();
        $this->assertStringContainsString('How do I make a booking?', $html);
        $this->assertStringContainsString('How do I cancel (void) a booking?', $html);
        $this->assertStringNotContainsString('How do I change slot prices?', $html, 'not a question for Staff');
        $this->assertStringContainsString('data-topic', $html);
        $this->assertSame(count(Faq::for($this->staff())), substr_count($html, 'class="faqi"'));
        $owner = $this->actingAs($this->owner())->get('/help')->getContent();
        $this->assertStringContainsString('How do I change slot prices?', $owner);
        $this->assertStringContainsString('Bookings', $owner);
        $this->assertStringContainsString('Prices', $owner);
    }
}
