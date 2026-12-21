<?php

namespace App\Models;

use App\Enums\ServiceCheckTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * One canvas of maximum faults, for one or more product types and single
 * products: keurpunten are shared between product types, and so are their
 * faults. A product in a set of its own is judged by that set, whatever set its
 * product type is in. A product type, and a product, is in one set at most, so
 * a keuring always knows which faults it is judged by.
 */
class FaultSet extends Model
{
    protected $fillable = ['name'];

    /** What the assistant calls the fields; the rules themselves are read with the maximum_faults tool. */
    protected array $activity_labels = [
        'name' => 'Naam',
    ];

    /**
     * The product types whose machines it judges, unless their product has a set
     * of its own (forProduct).
     *
     * @return MorphToMany<ProductType, $this>
     */
    public function productTypes(): MorphToMany
    {
        return $this->morphedByMany(ProductType::class, 'faultsetable')->withTimestamps();
    }

    /** @return MorphToMany<Product, $this> */
    public function products(): MorphToMany
    {
        return $this->morphedByMany(Product::class, 'faultsetable')->withTimestamps();
    }

    /** @return HasMany<FaultGroup, $this> */
    public function faultGroups(): HasMany
    {
        return $this->hasMany(FaultGroup::class);
    }

    /** @return HasMany<FaultCheck, $this> */
    public function faultChecks(): HasMany
    {
        return $this->hasMany(FaultCheck::class);
    }

    /** @return HasMany<FaultComparison, $this> */
    public function faultComparisons(): HasMany
    {
        return $this->hasMany(FaultComparison::class);
    }

    public static function forProductType(?ProductType $product_type): ?self
    {
        if ($product_type === null) {
            return null;
        }

        return self::whereHas('productTypes', fn ($query) => $query->where('product_types.id', $product_type->id))->first();
    }

    /** The set a machine of this product is judged by: its own, or else that of its product type. */
    public static function forProduct(?Product $product): ?self
    {
        if ($product === null) {
            return null;
        }

        return self::whereHas('products', fn ($query) => $query->where('products.id', $product->id))->first()
            ?? self::forProductType($product->productType);
    }

    /** The numeric keurpunten of its product types and of its products' types, each once, in the order a keuring shows them. */
    public function numericChecks(): Collection
    {
        return $this->numericChecksQuery()->with('group')->orderBy('order')->orderBy('id')->get();
    }

    /** @return Builder<ServiceCheck> */
    public function numericChecksQuery(): Builder
    {
        return ServiceCheck::query()
            ->where('type', ServiceCheckTypes::number->name)
            ->whereHas('productTypes', fn ($query) => $query->where(fn ($types) => $types
                ->whereIn('product_types.id', $this->productTypes()->select('product_types.id'))
                ->orWhereIn('product_types.id', $this->products()->select('products.product_type_id'))));
    }
}
