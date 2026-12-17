<?php

namespace App\Models;

use App\Support\Quantity;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Another unit a material can be booked in, beside its own usage unit: how many
 * of the own unit one of it holds, and its own sale price, if it has one. A unit
 * that does not say what it holds is booked without touching the stock, and
 * always has a price of its own. Changing one touches the material, so the
 * phones fetch it again.
 *
 * @property int $material_id
 * @property int $material_usage_unit_id
 * @property ?float $factor
 * @property ?float $price
 */
class MaterialUnit extends Model
{
    protected $fillable = [
        'material_id',
        'material_usage_unit_id',
        'factor',
        'price',
    ];

    protected $casts = [
        'factor' => 'float',
        'price' => 'float',
    ];

    protected $appends = ['name'];

    protected $hidden = ['material_id', 'created_at', 'updated_at', 'material', 'usageUnit'];

    protected $touches = ['material'];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function usageUnit(): BelongsTo
    {
        return $this->belongsTo(MaterialUsageUnit::class, 'material_usage_unit_id');
    }

    /** @return Attribute<?string, never> */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => $this->usageUnit?->name);
    }

    /** "Doos (12 Meter)": its name, and how many of the material's own unit it holds. */
    public function described(): string
    {
        $own = $this->material->usageUnit?->name;
        $contents = $this->factor === null
            ? 'telt niet mee in de voorraad'
            : Quantity::human($this->factor) . ($own ? ' ' . $own : '');

        return $this->name . ' (' . $contents . ')';
    }

    /** What one of it sells for: its own price, or that many of the material's own unit. */
    public function salePrice(): float
    {
        return $this->price ?? round((float) $this->factor * (float) $this->material->price, 2);
    }

    /**
     * How many of the material's own unit one booked in this unit takes from stock:
     * the material's own unit (null) one, a unit without contents none.
     */
    public static function stockFactorOf(?self $unit): float
    {
        return $unit === null ? 1.0 : (float) $unit->factor;
    }
}
