<?php

namespace App\Services\Retail;

use App\Exceptions\BookingException;
use App\Models\Turf;
use App\Models\User;
use App\Services\Audit;
use App\Services\Feed\FeedImages;
use App\Services\PermissionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Shop catalogue: products, categories, SKU and stock. Every stock change is a stock movement with user and reason (PRD §3.11). */
class ProductService
{
    public function __construct(private Audit $audit, private PermissionService $permissions, private FeedImages $images) {}

    /** @param array{name:string,price:int|string,stock?:int|string,category?:?string,sku?:?string} $in */
    public function create(User $user, array $in, ?UploadedFile $photo = null, bool $showOnSite = false): int
    {
        abort_unless($this->permissions->can($user, 'inventory.manage'), 403);
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw BookingException::invalid('Enter a product name (up to 120 characters).');
        }
        $price = $this->whole($in['price'] ?? null, 'Price must be a whole number of taka, at least ৳1.', 1);
        $stock = $this->whole($in['stock'] ?? 0, 'Stock must be a whole number, 0 or more.', 0);
        $turf = Turf::main();
        $photoPath = $photo ? $this->images->store($photo, 'store') : null;

        try {
            return $this->createRow($user, $in, $name, $price, $stock, $turf, $photoPath, $showOnSite);
        } catch (\Throwable $e) {
            $this->images->delete($photoPath);
            throw $e;
        }
    }

    private function createRow(User $user, array $in, string $name, int $price, int $stock, Turf $turf, ?string $photoPath, bool $showOnSite): int
    {
        return DB::transaction(function () use ($user, $in, $name, $price, $stock, $turf, $photoPath, $showOnSite) {
            if (DB::table('products')->where('turf_id', $turf->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                throw BookingException::invalid('A product with this name already exists.');
            }
            $categoryId = $this->categoryId($turf->id, (string) ($in['category'] ?? ''));
            $sku = trim((string) ($in['sku'] ?? ''));
            if ($sku !== '' && (mb_strlen($sku) > 40 || DB::table('products')->where(['turf_id' => $turf->id, 'sku' => $sku])->exists())) {
                throw BookingException::invalid('That SKU is already used (or too long).');
            }
            $id = DB::table('products')->insertGetId(['turf_id' => $turf->id, 'category_id' => $categoryId, 'sku' => $sku !== '' ? $sku : 'TMP-'.bin2hex(random_bytes(6)), 'name' => $name, 'photo_path' => $photoPath, 'price' => $price, 'stock_qty' => $stock, 'is_active' => true, 'show_on_site' => $showOnSite, 'created_at' => now(), 'updated_at' => now()]);
            if ($sku === '') {
                DB::table('products')->where('id', $id)->update(['sku' => 'P-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT)]);
            }
            if ($stock > 0) {
                $this->movement($id, $stock, $stock, 'restock', 'Opening stock', $user->id);
            }
            $this->audit->record('product.create', ['product', $id], null, ['name' => $name, 'price' => $price, 'stock' => $stock], $user);

            return $id;
        }, 3);
    }

    public function updatePrice(User $user, int $id, int|string $price, ?string $name = null): void
    {
        abort_unless($this->permissions->can($user, 'inventory.manage'), 403);
        $price = $this->whole($price, 'Price must be a whole number of taka, at least ৳1.', 1);
        DB::transaction(function () use ($user, $id, $price, $name) {
            $p = DB::table('products')->where('id', $id)->lockForUpdate()->first();
            abort_if($p === null, 404);
            $new = ['price' => $price];
            if ($name !== null && trim($name) !== '' && trim($name) !== $p->name) {
                $n = trim($name);
                if (mb_strlen($n) > 120 || DB::table('products')->where('turf_id', $p->turf_id)->where('id', '!=', $id)->whereRaw('LOWER(name) = ?', [mb_strtolower($n)])->exists()) {
                    throw BookingException::invalid('Choose another product name (it is used or too long).');
                }
                $new['name'] = $n;
            }
            DB::table('products')->where('id', $id)->update($new + ['updated_at' => now()]);
            $this->audit->record('product.update', ['product', $id], ['price' => $p->price, 'name' => $p->name], $new, $user);
        }, 3);
    }

    /**
     * The product on the public website (R37): the Owner (or Staff with inventory.manage) ticks it on, and may add, change or remove its photo.
     * The public sees the name, price, photo and Available / Sold out only.
     */
    public function setSite(User $user, int $id, bool $show, ?UploadedFile $photo = null, bool $removePhoto = false): void
    {
        abort_unless($this->permissions->can($user, 'inventory.manage'), 403);
        $new = $photo ? $this->images->store($photo, 'store') : null;
        $oldPath = null;
        try {
            DB::transaction(function () use ($user, $id, $show, $new, $removePhoto, &$oldPath) {
                $p = DB::table('products')->where('id', $id)->lockForUpdate()->first();
                abort_if($p === null, 404);
                $set = ['show_on_site' => $show, 'updated_at' => now()];
                if ($new !== null || $removePhoto) {
                    $set['photo_path'] = $new;
                    $oldPath = $p->photo_path;
                }
                DB::table('products')->where('id', $id)->update($set);
                $this->audit->record('product.site', ['product', $id], ['show' => (bool) $p->show_on_site], ['show' => $show, 'photo_changed' => $new !== null || $removePhoto], $user);
            }, 3);
        } catch (\Throwable $e) {
            $this->images->delete($new);
            throw $e;
        }
        $this->images->delete($oldPath);
    }

    public function setActive(User $user, int $id, bool $active): void
    {
        abort_unless($this->permissions->can($user, 'inventory.manage'), 403);
        DB::table('products')->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
        $this->audit->record($active ? 'product.show' : 'product.hide', ['product', $id], null, null, $user);
    }

    /**
     * Change the stock by a signed amount with a reason (restock, adjustment). Stock can never go below 0.
     */
    public function adjust(User $user, int $id, int|string $change, string $reason, ?string $note = null): int
    {
        abort_unless($this->permissions->can($user, 'inventory.manage'), 403);
        $change = is_int($change) ? $change : (preg_match('/^-?\d{1,6}$/', trim($change)) ? (int) $change : 0);
        if ($change === 0) {
            throw BookingException::invalid('Enter how many to add (+) or remove (−), as a whole number.');
        }
        if (! in_array($reason, ['restock', 'adjustment'], true)) {
            throw BookingException::invalid('Choose restock or adjustment.');
        }
        $note = $note === null ? null : mb_substr(trim($note), 0, 255);
        if ($reason === 'adjustment' && ($note === null || $note === '')) {
            throw BookingException::invalid('Write why the stock is changed.');
        }

        return DB::transaction(function () use ($user, $id, $change, $reason, $note) {
            $p = DB::table('products')->where('id', $id)->lockForUpdate()->first();
            abort_if($p === null, 404);
            $after = $p->stock_qty + $change;
            if ($after < 0) {
                throw BookingException::invalid("The stock cannot go below 0 (now {$p->stock_qty}).");
            }
            DB::table('products')->where('id', $id)->update(['stock_qty' => $after, 'updated_at' => now()]);
            $this->movement($id, $change, $after, $reason, $note, $user->id);
            $this->audit->record('product.stock', ['product', $id], ['stock' => $p->stock_qty], ['stock' => $after, 'reason' => $reason], $user);

            return $after;
        }, 3);
    }

    public function movement(int $productId, int $change, int $after, string $reason, ?string $note, int $userId, ?string $refType = null, ?int $refId = null): void
    {
        DB::table('stock_movements')->insert(['product_id' => $productId, 'change' => $change, 'balance_after' => $after, 'reason' => $reason, 'reference_type' => $refType, 'reference_id' => $refId, 'note' => $note, 'user_id' => $userId, 'created_at' => now()]);
    }

    private function categoryId(int $turfId, string $name): int
    {
        $name = trim($name) === '' ? 'Other' : mb_substr(trim($name), 0, 80);
        $id = DB::table('product_categories')->where(['turf_id' => $turfId, 'name' => $name])->value('id');

        return (int) ($id ?? DB::table('product_categories')->insertGetId(['turf_id' => $turfId, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function whole(mixed $v, string $message, int $min): int
    {
        $n = is_int($v) ? $v : ((is_string($v) && preg_match('/^\d{1,9}$/', trim($v))) ? (int) trim($v) : null);
        if ($n === null || $n < $min) {
            throw BookingException::invalid($message);
        }

        return $n;
    }
}
