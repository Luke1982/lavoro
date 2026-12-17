<?php

namespace App\Http\Requests\Concerns;

use App\Models\Product;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * A material needed to install a product may be left out when one or more of
 * the product's own optional parts come along. Only optional parts of this very
 * product can be named: a verplicht part always comes, and any other row is
 * not one of its parts.
 */
trait ValidatesInstallationMaterial
{
    /** @return array<string, array<int, mixed>> */
    protected function unlessPartRules(string $presence): array
    {
        return [
            'unless_productable_ids' => [$presence, 'nullable', 'array'],
            'unless_productable_ids.*' => ['integer', 'distinct', $this->unlessPartRule()],
        ];
    }

    protected function unlessPartRule(): Exists
    {
        /** @var Product $product */
        $product = $this->route('product');

        return Rule::exists('productables', 'id')
            ->where('product_id', $product->id)
            ->where('productable_type', Product::class)
            ->where('is_required', false);
    }

    public function messages(): array
    {
        return [
            ...$this->materialQuantityMessages(),
            'material_id.unique' => 'Dit materiaal staat al bij de montage van dit product.',
            'unless_productable_ids.*.exists' => 'Kies optionele onderdelen van dit product.',
        ];
    }
}
