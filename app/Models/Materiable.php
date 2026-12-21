<?php

namespace App\Models;

use App\Enums\DefaultMaterialPrompts;
use App\Enums\ProductMaterialPurposes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A material linked to a record, one row each. Booked on a werkbon or a taak,
 * perhaps for one of its storingen, it is stock used and work to invoice
 * (MateriableService), and has no type. On a product it is one of the
 * product's two lists, told apart by type: the materials that come along when
 * the product is offered on a quote, and the materials it takes to install it,
 * booked on the werkbon taak that delivers it.
 *
 * @property ?ProductMaterialPurposes $type
 * @property-read Model $materiable
 */
class Materiable extends Model
{
    protected $fillable = [
        'material_id',
        'materiable_type',
        'materiable_id',
        'type',
        'unless_productable_ids',
        'quantity',
        'material_unit_id',
        'prompt',
        'position',
    ];

    protected $casts = [
        'quantity' => 'float',
        'type' => ProductMaterialPurposes::class,
        'prompt' => DefaultMaterialPrompts::class,
        'unless_productable_ids' => 'array',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function materiable(): MorphTo
    {
        return $this->morphTo();
    }

    /** The lines booked on a werkbon or a taak: stock used, not a product's list. */
    public function scopeBooked(Builder $query): Builder
    {
        return $query->where('materiable_type', '!=', Product::class);
    }

    /** The rows of products' material lists. */
    public function scopeOnProducts(Builder $query): Builder
    {
        return $query->where('materiable_type', Product::class);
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

    /** The unit the row counts in: one of the material's other units, or null for its own. */
    public function materialUnit(): ?MaterialUnit
    {
        return $this->material?->findUnit($this->material_unit_id);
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
            'material_id' => $this->material_id,
            'name' => $this->material->name,
            ...$this->unitOption(),
            'divisable' => (bool) $this->material->divisable,
            'quantity' => $this->quantity,
            'unless_productable_ids' => $this->unlessPartIds(),
        ];
    }

    /**
     * A material that comes along on a quote, as the product page lists it and as
     * the question on a quote asks it, in the unit it is counted in. Needs
     * material.usageUnit loaded.
     *
     * @return array<string, mixed>
     */
    public function toMaterialDefaultOption(): array
    {
        return [
            'id' => $this->id,
            'material_id' => $this->material_id,
            'name' => $this->material->name,
            ...$this->unitOption(),
            'price' => $this->materialUnit()?->salePrice() ?? (float) ($this->material->price ?? 0),
            'quantity' => $this->quantity,
            'prompt' => $this->prompt->value,
        ];
    }

    /**
     * How the product page shows a row: the material's article number and its
     * category's icon. Needs material.category loaded.
     *
     * @return array{code: ?string, icon: ?string}
     */
    public function materialLooks(): array
    {
        return ['code' => $this->material->code, 'icon' => $this->material->category?->icon];
    }

    /**
     * The unit a row counts in, and the units it could count in, for the unit
     * question (MaterialUnitChoice).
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
}
