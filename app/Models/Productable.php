<?php

namespace App\Models;

use App\Enums\DefaultMaterialPrompts;
use App\Enums\ProductMaterialPurposes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphPivot;

/**
 * What belongs with a product, one row each: a part of a bundle (another
 * product), a standard material that comes along when the product is offered
 * on a quote, a material needed to install it, or, under a werkbon taak, the
 * parts that taak delivers on top of the verplichte ones and their aantallen. A
 * material per piece can be a part of a metre, so the quantity is a number
 * with decimals for every row; a part still only ever holds whole pieces.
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
        'purpose',
        'unless_productable_ids',
        'product_relation_id',
        'quantity',
        'material_unit_id',
        'flex_quantity',
        'is_required',
        'prompt',
        'position',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'flex_quantity' => 'boolean',
        'quantity' => 'float',
        'prompt' => DefaultMaterialPrompts::class,
        'purpose' => ProductMaterialPurposes::class,
        'unless_productable_ids' => 'array',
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

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'productable_id');
    }

    /**
     * The rows of the same product's parts list whose coming along makes this
     * material unnecessary: any one of them is enough.
     *
     * @return array<int, int>
     */
    public function unlessPartIds(): array
    {
        return array_map('intval', $this->unless_productable_ids ?? []);
    }

    /** The unit a material row counts in: one of the material's other units, or null for its own. */
    public function materialUnit(): ?MaterialUnit
    {
        return $this->material?->findUnit($this->material_unit_id);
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

    /** A material that comes along when the product is offered on a quote. */
    public function isMaterialDefault(): bool
    {
        return $this->productable_type === Material::class;
    }

    /**
     * A material needed to install the product, as the product page lists it,
     * in the unit it is counted in. Needs material.usageUnit loaded.
     *
     * @return array<string, mixed>
     */
    public function toInstallationMaterialOption(): array
    {
        return [
            'id' => $this->id,
            'material_id' => $this->productable_id,
            'name' => $this->material->name,
            ...$this->unitOption(),
            'divisable' => (bool) $this->material->divisable,
            'quantity' => $this->quantity,
            'unless_productable_ids' => $this->unlessPartIds(),
        ];
    }

    /**
     * The unit a material row counts in, and the units it could count in, for the
     * unit question (MaterialUnitChoice).
     *
     * @return array{unit: ?string, material_unit_id: ?int, usage_unit: ?array{id: int, name: string}, units: array<int, array{id: int, name: ?string, factor: ?float}>}
     */
    private function unitOption(): array
    {
        return [
            'unit' => $this->material->unitName($this->material_unit_id),
            'material_unit_id' => $this->material_unit_id,
            'usage_unit' => $this->material->usageUnit?->only(['id', 'name']),
            'units' => $this->material->units
                ->map(fn (MaterialUnit $unit) => ['id' => $unit->id, 'name' => $unit->name, 'factor' => $unit->factor])
                ->values()
                ->all(),
        ];
    }

    /**
     * How the product page shows a material row: its article number and its
     * category's icon. Needs material.category loaded.
     *
     * @return array{code: ?string, icon: ?string}
     */
    public function materialLooks(): array
    {
        return ['code' => $this->material->code, 'icon' => $this->material->category?->icon];
    }

    /**
     * A material default as the product page lists it and as the question on a
     * quote asks it, in the unit it is counted in. Needs material.usageUnit loaded.
     *
     * @return array<string, mixed>
     */
    public function toMaterialDefaultOption(): array
    {
        return [
            'id' => $this->id,
            'material_id' => $this->productable_id,
            'name' => $this->material->name,
            ...$this->unitOption(),
            'price' => $this->materialUnit()?->salePrice() ?? (float) ($this->material->price ?? 0),
            'quantity' => $this->quantity,
            'prompt' => $this->prompt->value,
        ];
    }
}
