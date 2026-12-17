<?php

namespace App\Http\Requests\Concerns;

use App\Models\MaterialUnit;
use App\Rules\DbRange;
use Illuminate\Validation\Validator;

/**
 * Another unit of a material: how many of the material's own unit it holds, more
 * than nothing, and a sale price of its own. Either may be left empty, not both:
 * without contents the price cannot be worked out from the material's. Adding one
 * and changing one ask it alike.
 */
trait ValidatesMaterialUnit
{
    /** @return array<string, array<int, mixed>> */
    protected function unitFactorAndPriceRules(bool $partial = false): array
    {
        $presence = $partial ? ['sometimes'] : [];

        return [
            'factor' => [...$presence, 'nullable', 'numeric', 'gt:0', DbRange::decimal(12, 4)],
            'price' => [...$presence, 'nullable', 'numeric', 'min:0', DbRange::decimal(12, 2)],
        ];
    }

    /** Refused on the field the person emptied: the contents of a unit they edit, otherwise the price. */
    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var ?MaterialUnit $unit */
            $unit = $this->route('unit');
            $factor = $this->has('factor') ? $this->input('factor') : $unit?->factor;
            $price = $this->has('price') ? $this->input('price') : $unit?->price;

            if (filled($factor) || filled($price)) {
                return;
            }

            if ($unit && !$this->has('price')) {
                $validator->errors()->add('factor', 'Dit mag alleen leeg als de eenheid een eigen verkoopprijs heeft. Vul die eerst in.');
            } else {
                $validator->errors()->add('price', 'Vul een verkoopprijs in. Zolang niet is ingevuld hoeveel erin gaat, kan Lavoro die niet uitrekenen.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'material_usage_unit_id.not_in' => 'Dit is al de eigen eenheid van het materiaal.',
            'material_usage_unit_id.unique' => 'Deze eenheid staat er al bij.',
            'factor.gt' => 'Vul een getal groter dan 0 in, of laat het leeg als je het niet weet.',
        ];
    }
}
