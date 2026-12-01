<?php

namespace App\Services\Retail;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\Booking\Money;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;

/**
 * POS checkout (docs/02 F8). One transaction: lock the product rows (in id order, so two checkouts cannot deadlock),
 * check the stock, deduct it, write sale + items + payment + stock movements. A failed checkout deducts nothing;
 * a repeated request_key returns the first sale. Prices always come from the database, never from the browser.
 */
class SaleService
{
    public function __construct(private BusinessClock $clock, private Audit $audit, private PermissionService $permissions, private ProductService $products) {}

    /**
     * @param  array{request_key:string,items:array<int,array{product_id:int|string,qty:int|string}>,method:string,reference?:?string,discount?:int|string}  $in
     * @return array{id:int,code:string,total:int,created:bool}
     */
    public function checkout(User $user, array $in): array
    {
        abort_unless($this->permissions->can($user, 'retail.checkout'), 403);
        $key = strtolower((string) ($in['request_key'] ?? ''));
        if (! preg_match('/^[0-9a-f-]{36}$/', $key)) {
            throw BookingException::invalid('The form is out of date. Please reload the page and try again.');
        }
        $lines = [];
        foreach ((array) ($in['items'] ?? []) as $item) {
            $pid = $this->whole($item['product_id'] ?? null);
            $qty = $this->whole($item['qty'] ?? null);
            if ($pid < 1 || $qty < 1 || $qty > 10000) {
                continue;   // an empty row of the cart
            }
            $lines[$pid] = ($lines[$pid] ?? 0) + $qty;
        }
        if ($lines === []) {
            throw BookingException::invalid('Add at least one product to the sale.');
        }
        ksort($lines);   // lock order = id order
        $reference = Money::checkMethod((string) ($in['method'] ?? ''), $in['reference'] ?? null);
        $method = (string) $in['method'];
        $discount = $this->whole($in['discount'] ?? 0);
        $turfId = Turf::main()->id;

        return DB::transaction(function () use ($user, $key, $lines, $method, $reference, $discount, $turfId) {
            $rows = DB::table('products')->whereIn('id', array_keys($lines))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            // (first plain read comes after the locks, so it sees what a parallel checkout just committed)
            $existing = DB::table('retail_sales')->where('request_key', $key)->first();
            if ($existing !== null) {
                return ['id' => (int) $existing->id, 'code' => $existing->code, 'total' => (int) $existing->total, 'created' => false];
            }
            $missing = [];
            $short = [];
            $subtotal = 0;
            foreach ($lines as $pid => $qty) {
                $p = $rows->get($pid);
                if ($p === null || ! $p->is_active) {
                    $missing[] = $p->name ?? "#{$pid}";

                    continue;
                }
                if ($p->stock_qty < $qty) {
                    $short[] = "{$p->name} (only {$p->stock_qty} left)";
                }
                $subtotal += $p->price * $qty;
            }
            if ($missing !== []) {
                throw BookingException::invalid('These products are not for sale: '.implode(', ', $missing).'.');
            }
            if ($short !== []) {
                throw BookingException::outOfStock($short);
            }
            if ($discount >= $subtotal) {
                throw BookingException::invalid('The discount must be less than the order total.');
            }
            $total = $subtotal - $discount;
            $now = $this->clock->now()->format('Y-m-d H:i:s');
            $id = DB::table('retail_sales')->insertGetId(['turf_id' => $turfId, 'code' => 'TMP-'.bin2hex(random_bytes(6)), 'request_key' => $key, 'subtotal' => $subtotal, 'total' => $total, 'status' => 'completed', 'sold_by' => $user->id, 'sold_at' => $now, 'created_at' => now(), 'updated_at' => now()]);
            $code = 'RS-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
            DB::table('retail_sales')->where('id', $id)->update(['code' => $code]);
            foreach ($lines as $pid => $qty) {
                $p = $rows->get($pid);
                DB::table('retail_sale_items')->insert(['retail_sale_id' => $id, 'product_id' => $pid, 'name_snapshot' => $p->name, 'sku_snapshot' => $p->sku, 'unit_price' => $p->price, 'qty' => $qty, 'line_total' => $p->price * $qty, 'created_at' => now(), 'updated_at' => now()]);
                $after = $p->stock_qty - $qty;
                DB::table('products')->where('id', $pid)->update(['stock_qty' => $after, 'updated_at' => now()]);
                $this->products->movement($pid, -$qty, $after, 'sale', null, $user->id, 'retail_sale', $id);
            }
            DB::table('retail_payments')->insert(['retail_sale_id' => $id, 'amount' => $total, 'method' => $method, 'reference' => $reference, 'received_at' => $now, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record('retail.sale', ['retail_sale', $id], null, ['code' => $code, 'total' => $total, 'method' => $method], $user);

            return ['id' => $id, 'code' => $code, 'total' => $total, 'created' => true];
        }, 3);
    }

    private function whole(mixed $v): int
    {
        if (is_int($v)) {
            return $v;
        }

        return (is_string($v) && preg_match('/^\d{1,9}$/', trim($v))) ? (int) trim($v) : 0;
    }
}
