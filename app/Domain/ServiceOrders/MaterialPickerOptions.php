<?php

namespace App\Domain\ServiceOrders;

use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\MaterialUsageUnit;
use Illuminate\Support\Collection;

/**
 * What a screen that books materials on a werkbon hands its picker: a short
 * catalogue whole, a long one searched as you type, and the categories and
 * units to make a new material with.
 */
class MaterialPickerOptions
{
    /** Up to this many materials go to the screen whole; past it the picker searches the server. */
    public const WHOLE_UP_TO = 50;

    private ?Collection $materials = null;

    private ?int $count = null;

    /** The catalogue the screen receives, empty when it is searched instead. */
    private function materials(): Collection
    {
        return $this->materials ??= $this->searched() ? collect() : Material::with(['usageUnit', 'units'])->get();
    }

    private function searched(): bool
    {
        return ($this->count ??= Material::count()) > self::WHOLE_UP_TO;
    }

    /**
     * Only the catalogue, for a screen that picks materials without making new ones.
     *
     * @param  bool  $with_prices  whether this reader may see what a material costs on a werkbon
     * @return array{allMaterials: Collection, materialsUseAjax: bool}
     */
    public function catalogue(bool $with_prices): array
    {
        if (!$with_prices) {
            $this->materials()->each->hidePrices();
        }

        return [
            'allMaterials' => $this->materials(),
            'materialsUseAjax' => $this->searched(),
        ];
    }

    /**
     * @param  bool  $with_prices  whether this reader may see what a material costs on a werkbon
     * @return array{allMaterials: Collection, materialsUseAjax: bool, materialCategories: Collection, materialUsageUnits: Collection}
     */
    public function props(bool $with_prices): array
    {
        return [
            ...$this->catalogue($with_prices),
            'materialCategories' => MaterialCategory::orderBy('name')->get(['id', 'name']),
            'materialUsageUnits' => MaterialUsageUnit::orderBy('name')->get(['id', 'name']),
        ];
    }
}
