<?php

namespace App\Domain\Offline;

use App\Domain\Products\ProductDeliveries;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * The product codes as a phone keeps them, so a scanned product is found with
 * or without internet, together with the open tasks that deliver one
 * (ProductDeliveries). Per product only what finding it needs: its name, its
 * own article number and every supplier's, never a price.
 *
 * The products are those this person may see, and those their tasks deliver,
 * which a mechanic may not see otherwise: a product that is new at this
 * customer is on no machine of theirs yet. Each says whether its page may be
 * opened (`can_open`), as the server's lookup does. Without `since` it is the whole
 * list; with `since` what changed from then on, the delivered products always,
 * and the ids of every product on the list, so the phone drops the rest. The
 * tasks always come whole: they are few, and planning changes them without a
 * date on any product.
 */
class OfflineProducts
{
    private const OVERLAP_MINUTES = 5;

    /**
     * @return array{synced_at: string, full: bool, products: list<array<string, mixed>>, ids: ?list<int>, deliveries: list<array<string, mixed>>}
     */
    public static function since(?CarbonInterface $since, User $user): array
    {
        $synced_at = Date::now()->startOfSecond();
        $deliveries = app(ProductDeliveries::class)->for($user);
        $delivered_ids = ProductDeliveries::productIds($deliveries);
        $visible_ids = Product::visibleTo($user)->pluck('products.id')->flip();
        $products = [];

        $catalogue = Product::visibleTo($user)
            ->when($since, fn ($changed) => $changed->where('updated_at', '>=', $since->copy()->subMinutes(self::OVERLAP_MINUTES)))
            ->select('products.id');

        Product::query()
            ->where(fn ($query) => $query->whereIn('id', $catalogue)->orWhereIn('id', $delivered_ids))
            ->with(['brand:id,name', 'suppliers:id,name'])
            ->select(['id', 'brand_id', 'model', 'part_no', 'active'])
            ->lazyById(2000)
            ->each(function (Product $product) use (&$products, $visible_ids): void {
                $products[] = self::row($product) + ['can_open' => $visible_ids->has($product->id)];
            });

        return [
            'synced_at' => $synced_at->toIso8601String(),
            'full' => $since === null,
            'products' => $products,
            'ids' => $since ? $visible_ids->keys()->merge($delivered_ids)->unique()->sort()->values()->all() : null,
            'deliveries' => $deliveries->all(),
        ];
    }

    /**
     * One product as the phone keeps it, and as the scanner shows it when the
     * server is asked instead (FindProductsByCodeAction). Needs `brand` and
     * `suppliers` loaded.
     *
     * @return array<string, mixed>
     */
    public static function row(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->display_name ?? 'Product #' . $product->id,
            'part_no' => $product->part_no,
            'is_active' => (bool) $product->active,
            'article_numbers' => $product->suppliers
                ->filter(fn (Supplier $supplier) => filled($supplier->pivot->article_number))
                ->map(fn (Supplier $supplier) => ['supplier' => $supplier->name, 'number' => $supplier->pivot->article_number])
                ->values()
                ->all(),
        ];
    }
}
