<?php

namespace App\Http\Controllers;

use App\Services\Retail\SaleService;
use App\Services\Settings;
use App\Support\BusinessClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(): View
    {
        $products = DB::table('products')->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->where('products.is_active', true)->orderBy('product_categories.name')->orderBy('products.name')
            ->get(['products.id', 'products.name', 'products.sku', 'products.price', 'products.stock_qty', 'product_categories.name as category']);

        return view('pos.index', ['products' => $products, 'requestKey' => (string) Str::uuid()]);
    }

    public function checkout(Request $request, SaleService $sales): RedirectResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'string', 'max:36'], 'items' => ['required', 'array'], 'items.*.product_id' => ['nullable'], 'items.*.qty' => ['nullable'],
            'method' => ['required', 'string', 'max:20'], 'reference' => ['nullable', 'string', 'max:100'], 'discount' => ['nullable', 'string', 'max:9'],
        ]);
        $r = $sales->checkout($request->user(), $data);

        return redirect()->route('pos.receipt', $r['code'])->with('status', "Sale {$r['code']} completed.");
    }

    public function history(Request $request, BusinessClock $clock): View
    {
        $date = (string) $request->query('date', $clock->today());
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : $clock->today();
        $q = DB::table('retail_sales')->join('users', 'users.id', '=', 'retail_sales.sold_by')->join('retail_payments', 'retail_payments.retail_sale_id', '=', 'retail_sales.id')
            ->whereBetween('sold_at', ["{$date} 00:00:00", "{$date} 23:59:59"])->orderByDesc('retail_sales.id');
        if ($request->user()->role === 'pos_operator') {
            $q->where('retail_sales.sold_by', $request->user()->id);   // a POS operator sees their own sales only
        }
        $sales = $q->get(['retail_sales.code', 'sold_at', 'total', 'status', 'retail_payments.method', 'users.role as by']);

        return view('pos.history', ['date' => $date, 'sales' => $sales]);
    }

    public function receipt(Request $request, string $code, Settings $settings): View
    {
        $sale = DB::table('retail_sales')->where('code', $code)->first();
        abort_if($sale === null || ($request->user()->role === 'pos_operator' && (int) $sale->sold_by !== $request->user()->id), 404);

        return view('pos.receipt', [
            'sale' => $sale, 'items' => DB::table('retail_sale_items')->where('retail_sale_id', $sale->id)->orderBy('id')->get(),
            'payment' => DB::table('retail_payments')->where('retail_sale_id', $sale->id)->first(), 'footer' => $settings->get('receipt_footer'),
        ]);
    }
}
