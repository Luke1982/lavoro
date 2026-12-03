<?php

namespace App\Domain\Faults;

use App\Domain\Signals\Faults\FaultSetChanged;
use App\Domain\Signals\Signals;
use App\Models\FaultSet;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Making, changing and removing fault sets. Whatever changes which product
 * types or products a set is for changes the faults of their keuringen, so each
 * says so with the product types and products it touched, also those it let go of.
 */
final class FaultSets
{
    public function __construct(private readonly FaultCanvas $canvas) {}

    /**
     * @param  array<int, int>  $product_type_ids
     * @param  array<int, int>  $product_ids
     */
    public function create(string $name, array $product_type_ids, array $product_ids): FaultSet
    {
        return DB::transaction(function () use ($name, $product_type_ids, $product_ids) {
            $set = FaultSet::create(['name' => $name]);
            $set->productTypes()->attach($product_type_ids);
            $set->products()->attach($product_ids);
            Signals::dispatch(new FaultSetChanged($set, $product_type_ids, $product_ids));

            return $set;
        });
    }

    /**
     * @param  array<int, int>  $product_type_ids
     * @param  array<int, int>  $product_ids
     */
    public function update(FaultSet $set, string $name, array $product_type_ids, array $product_ids): void
    {
        DB::transaction(function () use ($set, $name, $product_type_ids, $product_ids) {
            $types_before = $set->productTypes()->pluck('product_types.id')->all();
            $products_before = $set->products()->pluck('products.id')->all();
            $set->update(['name' => $name]);
            $set->productTypes()->sync($product_type_ids);
            $set->products()->sync($product_ids);

            $touched_types = self::changed($types_before, $product_type_ids);
            $touched_products = self::changed($products_before, $product_ids);

            if ($touched_types !== [] || $touched_products !== []) {
                Signals::dispatch(new FaultSetChanged($set, $touched_types, $touched_products));
            }
        });
    }

    public function remove(FaultSet $set): void
    {
        DB::transaction(function () use ($set) {
            $product_type_ids = $set->productTypes()->pluck('product_types.id')->all();
            $product_ids = $set->products()->pluck('products.id')->all();
            $this->canvas->clear($set);
            $set->productTypes()->detach();
            $set->products()->detach();
            Signals::dispatch(new FaultSetChanged($set, $product_type_ids, $product_ids));
            $set->delete();
        });
    }

    /** A product that is deleted leaves its set, which would otherwise keep a link to nothing. */
    public function release(Product $product): void
    {
        FaultSet::whereHas('products', fn ($query) => $query->where('products.id', $product->id))
            ->get()
            ->each(function (FaultSet $set) use ($product) {
                $set->products()->detach($product->id);
                Signals::dispatch(new FaultSetChanged($set, [], [$product->id]));
            });
    }

    /** The ids that are in one list and not in the other: what joined, and what left. */
    private static function changed(array $before, array $after): array
    {
        return array_values(array_unique(array_merge(array_diff($before, $after), array_diff($after, $before))));
    }
}
