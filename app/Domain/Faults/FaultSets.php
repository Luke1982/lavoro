<?php

namespace App\Domain\Faults;

use App\Domain\Signals\Faults\FaultSetChanged;
use App\Domain\Signals\Signals;
use App\Models\FaultSet;
use Illuminate\Support\Facades\DB;

/**
 * Making, changing and removing fault sets. Whatever changes which product
 * types a set is for changes the faults of their keuringen, so each says so
 * with the product types it touched, also those it let go of.
 */
final class FaultSets
{
    public function __construct(private readonly FaultCanvas $canvas) {}

    /** @param  array<int, int>  $product_type_ids */
    public function create(string $name, array $product_type_ids): FaultSet
    {
        return DB::transaction(function () use ($name, $product_type_ids) {
            $set = FaultSet::create(['name' => $name]);
            $set->productTypes()->attach($product_type_ids);
            Signals::dispatch(new FaultSetChanged($set, $product_type_ids));

            return $set;
        });
    }

    /** @param  array<int, int>  $product_type_ids */
    public function update(FaultSet $set, string $name, array $product_type_ids): void
    {
        DB::transaction(function () use ($set, $name, $product_type_ids) {
            $before = $set->productTypes()->pluck('product_types.id')->all();
            $set->update(['name' => $name]);
            $set->productTypes()->sync($product_type_ids);

            $touched = array_values(array_unique(array_merge(
                array_diff($before, $product_type_ids),
                array_diff($product_type_ids, $before),
            )));

            if ($touched !== []) {
                Signals::dispatch(new FaultSetChanged($set, $touched));
            }
        });
    }

    public function remove(FaultSet $set): void
    {
        DB::transaction(function () use ($set) {
            $product_type_ids = $set->productTypes()->pluck('product_types.id')->all();
            $this->canvas->clear($set);
            $set->productTypes()->detach();
            Signals::dispatch(new FaultSetChanged($set, $product_type_ids));
            $set->delete();
        });
    }
}
