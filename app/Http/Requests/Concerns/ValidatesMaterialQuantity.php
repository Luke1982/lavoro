<?php

namespace App\Http\Requests\Concerns;

use App\Models\Material;
use Illuminate\Validation\Rule;

/**
 * How many of a material, and in which unit: a whole number, unless the material
 * is divisable, in its own usage unit or one of its other units. Booking it on a
 * werkbon, changing that line, moving it into or out of a vehicle and putting it
 * on a quote or a product ask it alike.
 */
trait ValidatesMaterialQuantity
{
    /** @return array<int, string> */
    protected function materialQuantityRule(?Material $material, string $presence = 'required'): array
    {
        return $material && !$material->divisable
            ? [$presence, 'integer', 'min:1']
            : [$presence, 'numeric', 'min:0.01'];
    }

    /**
     * How many of a material one piece of a product takes: as materialQuantityRule(),
     * up to 99999.
     *
     * @return array<int, string>
     */
    protected function perProductQuantityRule(?Material $material): array
    {
        return [...$this->materialQuantityRule($material), 'max:99999'];
    }

    /**
     * One of the material's other units, or none for its own usage unit. With
     * $in_stock only a unit that says what it holds, for a move of stock itself.
     *
     * @return array<int, mixed>
     */
    protected function materialUnitRule(?Material $material, bool $in_stock = false): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('material_units', 'id')
                ->where('material_id', $material?->id ?? 0)
                ->when($in_stock, fn ($exists) => $exists->whereNotNull('factor')),
        ];
    }

    /** @return array<string, string> */
    protected function materialQuantityMessages(): array
    {
        return [
            'material_unit_id.exists' => 'Kies een eenheid van dit materiaal.',
            'quantity.integer' => 'Dit materiaal is niet deelbaar. Voer een heel getal in.',
            'quantity.numeric' => 'Voer een geldig aantal in.',
            'quantity.min' => 'Het aantal moet minimaal :min zijn.',
        ];
    }
}
