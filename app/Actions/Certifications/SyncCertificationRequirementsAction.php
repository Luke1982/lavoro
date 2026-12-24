<?php

namespace App\Actions\Certifications;

use App\Domain\Signals\Certifications\CertificationRequirementsChanged;
use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\NameListChange;
use App\Models\Certification;
use App\Models\Product;
use App\Models\ProductType;
use Illuminate\Support\Facades\DB;

/**
 * Which product types and products ask for a certification on their keuringen.
 * Every change goes through here, so the certification's timeline tells each one
 * with the list before and after.
 */
class SyncCertificationRequirementsAction
{
    /**
     * @param  array<int, int>  $product_type_ids
     * @param  array<int, int>  $product_ids
     */
    public function handle(Certification $certification, array $product_type_ids, array $product_ids): void
    {
        $this->relink($certification, ['productTypes' => $product_type_ids, 'products' => $product_ids]);
    }

    /**
     * A product or product type that is deleted stops asking for certifications.
     * The link is a morph the database cannot cascade, so it would stay behind.
     */
    public function release(Product|ProductType $record): void
    {
        $relation = $record instanceof Product ? 'products' : 'productTypes';

        Certification::with($relation)
            ->whereHas($relation, fn ($query) => $query->whereKey($record->id))
            ->get()
            ->each(fn (Certification $certification) => $this->relink($certification, [
                $relation => $certification->{$relation}->except($record->id)->modelKeys(),
            ]));
    }

    /** @param  array<'productTypes'|'products', array<int, int>>  $ids_by_relation  a relation left out stays as it is */
    private function relink(Certification $certification, array $ids_by_relation): void
    {
        DB::transaction(function () use ($certification, $ids_by_relation) {
            $product_types_before = $this->productTypeNames($certification);
            $products_before = $this->productNames($certification);

            foreach ($ids_by_relation as $relation => $ids) {
                $certification->{$relation}()->sync($ids);
            }

            $product_types = new NameListChange($product_types_before, $this->productTypeNames($certification));
            $products = new NameListChange($products_before, $this->productNames($certification));

            if (!$product_types->isEmpty() || !$products->isEmpty()) {
                Signals::dispatch(new CertificationRequirementsChanged($certification, $product_types, $products));
            }
        });
    }

    /** @return array<int, string> */
    private function productTypeNames(Certification $certification): array
    {
        return array_intersect_key(ProductType::pathMap(), array_flip($certification->productTypes()->pluck('product_types.id')->all()));
    }

    /** @return array<int, string> */
    private function productNames(Certification $certification): array
    {
        return $certification->products()->with('brand')->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => $product->display_name])
            ->all();
    }
}
