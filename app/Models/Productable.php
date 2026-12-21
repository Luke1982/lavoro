<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphPivot;

/**
 * A product linked to a record, one row each: a part of a bundle (another
 * product), or, under a werkbon taak, a part that taak delivers on top of the
 * verplichte ones and its aantal. A material linked to a product is not one of
 * these: it is a row of materiables (Materiable), as a material on a werkbon is.
 */
class Productable extends MorphPivot
{
    protected $table = 'productables';

    /**
     * The table has an id of its own, unlike the anonymous pivots MorphPivot assumes, and
     * rows are addressed by it everywhere — a part slot on a machine points at one.
     */
    public $incrementing = true;

    protected $fillable = [
        'product_id',
        'productable_type',
        'productable_id',
        'product_relation_id',
        'quantity',
        'flex_quantity',
        'is_required',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'flex_quantity' => 'boolean',
        'quantity' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function productRelation()
    {
        return $this->belongsTo(ProductRelation::class);
    }

    public function childProduct()
    {
        return $this->belongsTo(Product::class, 'productable_id');
    }

    /** The lines of parts lists, as isComponent() tells one apart. */
    public function scopeComponents(Builder $query): Builder
    {
        return $query->where('productable_type', Product::class);
    }

    /**
     * A line of a product's parts list. The same table also holds the aantallen a
     * werkbon taak chose, under another productable_type, and those are not.
     */
    public function isComponent(): bool
    {
        return $this->productable_type === Product::class && $this->childProduct !== null;
    }
}
