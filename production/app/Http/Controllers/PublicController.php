<?php

namespace App\Http\Controllers;

use App\Models\Turf;
use App\Services\Booking\SlotService;
use App\Services\Feed\FeedImages;
use App\Services\Feed\FeedService;
use App\Services\Feed\OfferBanners;
use App\Services\Online\OnlineBookingService;
use App\Services\PriceService;
use App\Services\Public\LiveService;
use App\Services\Public\NewsService;
use App\Services\Public\PublicSlots;
use App\Services\Settings;
use App\Support\BusinessClock;
use App\Support\OpenPayments;
use App\Support\Seo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The login-free public site (R24, R25): Slots, News, Live. Never any customer data. */
class PublicController extends Controller
{
    private function contact(Settings $settings): array
    {
        $phone = trim((string) $settings->get('contact_phone'));

        return ['phone' => $phone, 'tel' => preg_replace('/[^0-9+]/', '', $phone)];
    }

    public function slots(Request $request, PublicSlots $public, BusinessClock $clock, NewsService $news, Settings $settings): View|Response
    {
        $today = $clock->today();
        $max = $public->maxDate();
        $date = (string) $request->query('date', $today);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? max($today, min($date, $max)) : $today;
        $list = $public->forDate($date);
        $todayList = $date === $today ? $list : $public->forDate($today);
        $todayFree = array_values(array_filter($todayList, fn ($s) => $s['status'] === 'Available'));
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $clock->addDays($today, $i);
            if ($d <= $max) {
                $days[] = $d;
            }
        }
        if (! in_array($date, $days, true)) {
            $days[] = $date;
        }
        // R65: late in the day only a few slots are left, which looks as if only those can be booked. So the board always shows at least 16 coming slots:
        // today's remaining ones, then the first slots of tomorrow under a clear "Tomorrow" heading (only on the "today" view, and only inside the days the public may see).
        $more = null;
        if ($date === $today) {
            $left = count(array_filter($list, fn ($s) => $s['status'] !== 'Ended'));
            $tomorrow = $clock->addDays($today, 1);
            if ($left < 16 && $tomorrow <= $max) {
                $take = array_slice(array_values(array_filter($public->forDate($tomorrow), fn ($s) => $s['status'] !== 'Ended')), 0, 16 - $left);
                $more = ['date' => $tomorrow, 'list' => array_map(fn ($s) => $s + ['date' => $tomorrow], $take)];
            }
        }
        $latest = $news->published()[0] ?? null;
        // R77: this browser's own open payments (from its cookie): shown on top, and their slots are marked. Nobody else ever sees them.
        $open = app(OnlineBookingService::class)->openList(OpenPayments::tokens($request));
        $mine = [];
        foreach ($open as $c) {
            $mine[$c->slot_date.'#'.$c->slot_no] = $c;
        }

        $page = view('public.slots', [
            'payOpen' => $open, 'mine' => $mine,
            'more' => $more,
            'date' => $date, 'today' => $today, 'max' => $max, 'publicDays' => (int) $settings->get('public_slots_days'), 'list' => $list, 'days' => $days, 'free' => count(array_filter($list, fn ($s) => $s['status'] === 'Available')),
            'todayFree' => $todayFree, 'nextFree' => $todayFree[0] ?? null, 'fromPrice' => app(PriceService::class)->regularLowest(Turf::main()->id), 'latest' => $latest,
            'contact' => $this->contact($settings), 'live' => app(LiveService::class)->publicState()['live'],
            'onlineOpen' => app(OnlineBookingService::class)->availability()['open'], 'offer' => $settings->offer(), 'banners' => app(OfferBanners::class)->visible(),
        ]);

        return $open === [] ? $page : response($page)->header('Cache-Control', 'no-store, private');
    }

    /** "Football turf in Khulna": the facts a person (and Google) looks for: where, how much, when, how to book (R63). Everything comes from the real settings. */
    public function about(Settings $settings): View
    {
        $from = Seo::lowest();

        return view('public.about', ['faq' => Seo::faq(), 'from' => $from, 'place' => $settings->publicInfo(), 'contact' => $this->contact($settings), 'live' => app(LiveService::class)->publicState()['live']]);
    }

    public function news(NewsService $news, Settings $settings): View
    {
        return view('public.news', ['posts' => $news->published(), 'stories' => app(FeedService::class)->activeStories(), 'contact' => $this->contact($settings), 'live' => app(LiveService::class)->publicState()['live']]);
    }

    /** The public Store (R37): only what the Owner ticked; name, price, photo, category and Available / Sold out. Never stock numbers, SKU or cost. */
    public function store(Request $request, Settings $settings): View
    {
        $images = app(FeedImages::class);
        $cat = trim((string) $request->query('category', ''));
        $rows = DB::table('products')->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->where('products.is_active', true)->where('products.show_on_site', true)
            ->orderBy('product_categories.name')->orderBy('products.name')->limit(300)
            ->get(['products.id', 'products.name', 'products.price', 'products.stock_qty', 'products.photo_path', 'product_categories.name as category']);
        $categories = $rows->pluck('category')->filter()->unique()->values()->all();
        $items = $rows->when($cat !== '' && in_array($cat, $categories, true), fn ($c) => $c->where('category', $cat))
            ->map(fn ($p) => ['name' => $p->name, 'price' => (int) $p->price, 'category' => $p->category, 'photo' => $images->url($p->photo_path), 'available' => $p->stock_qty > 0])->values()->all();

        return view('public.store', ['items' => $items, 'categories' => $categories, 'cat' => in_array($cat, $categories, true) ? $cat : '', 'contact' => $this->contact($settings), 'live' => app(LiveService::class)->publicState()['live']]);
    }

    public function live(LiveService $live, PublicSlots $public, Settings $settings): View
    {
        $state = $live->publicState();
        $free = array_slice(array_values(array_filter($public->forDate(app(BusinessClock::class)->today()), fn ($s) => $s['status'] === 'Available')), 0, 3);

        return view('public.live', ['state' => $state, 'live' => $state['live'], 'free' => $free, 'contact' => $this->contact($settings), 'footage' => $settings->publicInfo()['footage']]);
    }

    public function apiSlots(Request $request, PublicSlots $public, BusinessClock $clock): JsonResponse
    {
        $date = (string) $request->query('date', $clock->today());

        return response()->json(SlotService::machineTimes($public->forDate($date)))->header('Cache-Control', 'public, max-age=5');
    }

    public function apiLive(LiveService $live): JsonResponse
    {
        return response()->json($live->publicState())->header('Cache-Control', 'no-store');
    }
}
