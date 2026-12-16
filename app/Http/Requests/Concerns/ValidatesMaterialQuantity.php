<?php

namespace App\Http\Requests\Concerns;

use App\Models\Material;

/**
 * How many of a material: a whole number, unless the material is divisable.
 * Booking it on a werkbon, changing that line and moving it into or out of a
 * vehicle ask it alike.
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

    /** @return array<string, string> */
    protected function materialQuantityMessages(): array
    {
        return [
            'quantity.integer' => 'Dit materiaal is niet deelbaar. Voer een heel getal in.',
            'quantity.numeric' => 'Voer een geldig aantal in.',
            'quantity.min' => 'Het aantal moet minimaal :min zijn.',
        ];
    }
}
