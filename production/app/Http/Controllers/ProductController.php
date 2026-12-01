<?php

namespace App\Http\Controllers;

use App\Services\Feed\FeedImages;
use App\Services\Retail\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('products.index', [
            'products' => DB::table('products')->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')->orderBy('products.name')
                ->get(['products.id', 'products.name', 'products.sku', 'products.price', 'products.stock_qty', 'products.is_active', 'products.show_on_site', 'products.photo_path', 'product_categories.name as category']),
            'images' => app(FeedImages::class),
            'categories' => DB::table('product_categories')->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request, ProductService $products): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'price' => ['required', 'string', 'max:9'], 'stock' => ['nullable', 'string', 'max:9'], 'category' => ['nullable', 'string', 'max:80'], 'sku' => ['nullable', 'string', 'max:40'], 'photo' => ['nullable', 'file', 'max:'.config('feed.max_kb')], 'show_on_site' => ['nullable', 'boolean']]);
        $products->create($request->user(), $data, $request->file('photo'), $request->boolean('show_on_site'));

        return back()->with('status', 'Product added.');
    }

    public function update(Request $request, ProductService $products, int $id): RedirectResponse
    {
        $data = $request->validate(['price' => ['required', 'string', 'max:9'], 'name' => ['nullable', 'string', 'max:120']]);
        $products->updatePrice($request->user(), $id, $data['price'], $data['name'] ?? null);

        return back()->with('status', 'Product saved.');
    }

    public function adjust(Request $request, ProductService $products, int $id): RedirectResponse
    {
        $data = $request->validate(['change' => ['required', 'string', 'max:8'], 'reason' => ['required', 'in:restock,adjustment'], 'note' => ['nullable', 'string', 'max:255']]);
        $after = $products->adjust($request->user(), $id, $data['change'], $data['reason'], $data['note'] ?? null);

        return back()->with('status', "Stock is now {$after}.");
    }

    public function site(Request $request, ProductService $products, int $id): RedirectResponse
    {
        $request->validate(['photo' => ['nullable', 'file', 'max:'.config('feed.max_kb')], 'show_on_site' => ['nullable', 'boolean'], 'remove_photo' => ['nullable', 'boolean']]);
        $products->setSite($request->user(), $id, $request->boolean('show_on_site'), $request->file('photo'), $request->boolean('remove_photo'));

        return back()->with('status', 'Website settings saved.');
    }

    public function active(Request $request, ProductService $products, int $id): RedirectResponse
    {
        $products->setActive($request->user(), $id, $request->boolean('active'));

        return back()->with('status', 'Saved.');
    }
}
