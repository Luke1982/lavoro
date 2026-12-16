<?php

namespace App\Actions\Products;

use App\Domain\Offline\OfflineProducts;
use App\Domain\Products\ProductDeliveries;
use App\Models\Product;
use App\Models\User;
use App\Support\ScannedCode;
use Illuminate\Support\Collection;

/**
 * The products a scanned code belongs to: the product's own article number or
 * the one a supplier sells it under, whole codes only (ScannedCode). Of the
 * products this person may see, and of those their open tasks deliver; each
 * with those tasks and whether its page may be opened.
 */
class FindProductsByCodeAction
{
    public function __construct(private ProductDeliveries $deliveries) {}

    /**
     * @return Collection<int, array<string, mixed>> each as the phone keeps it (OfflineProducts::row), with `matched_on`, `can_open` and `deliveries`
     */
    public function execute(string $code, User $user): Collection
    {
        $scanned = ScannedCode::read($code);

        if ($scanned->spellings === []) {
            return collect();
        }

        $deliveries = $this->deliveries->for($user);
        $visible = Product::visibleTo($user)->select('products.id');

        $products = Product::query()
            ->where(fn ($query) => $query
                ->whereIn('part_no', $scanned->spellings)
                ->orWhereHas('suppliers', fn ($suppliers) => $suppliers->whereIn('suppliables.article_number', $scanned->spellings)))
            ->where(fn ($query) => $query
                ->whereIn('id', $visible)
                ->orWhereIn('id', ProductDeliveries::productIds($deliveries)))
            ->with(['brand:id,name', 'suppliers:id,name'])
            ->orderByDesc('active')
            ->orderBy('model')
            ->limit(25)
            ->get();

        $openable = Product::visibleTo($user)->whereKey($products->modelKeys())->pluck('products.id')->all();

        return $products->map(fn (Product $product) => OfflineProducts::row($product) + [
            'matched_on' => $scanned->matchedOn(['Artikelnummer' => $product->part_no], $product->suppliers),
            'can_open' => in_array($product->id, $openable, true),
            'deliveries' => ProductDeliveries::of($deliveries, $product->id),
        ]);
    }
}
