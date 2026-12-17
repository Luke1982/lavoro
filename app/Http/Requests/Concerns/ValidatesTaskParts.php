<?php

namespace App\Http\Requests\Concerns;

use App\Models\Product;
use App\Models\Productable;
use App\Services\TaskInstanceBundleService;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * What a werkbon taak settles about the parts of its product, which the product does
 * not: the aantal of a bundle part that is flex (one omvormer with however many panelen
 * this roof takes), and whether an optional part comes along.
 *
 * Creating a taak and changing one raise the same questions — is this part of the
 * product, is it named twice, and does every verplicht part have a number — so both ask
 * them here.
 */
trait ValidatesTaskParts
{
    protected function validateFlexQuantities(Validator $validator, ?Product $product): void
    {
        $rows = $this->input('flex_parts', []);
        $flex_parts = $this->flexPartsOf($product);

        if ($flex_parts->isEmpty()) {
            if ($rows !== []) {
                $validator->errors()->add(
                    'flex_parts',
                    'Dit product heeft geen onderdelen met een vrij aantal.'
                );
            }

            return;
        }

        $quantities = [];

        foreach ($rows as $index => $row) {
            $product_id = (int) ($row['product_id'] ?? 0);

            if (!$flex_parts->has($product_id)) {
                $validator->errors()->add(
                    "flex_parts.{$index}.product_id",
                    'Dit onderdeel heeft geen vrij aantal binnen deze bundel.'
                );

                continue;
            }

            if (array_key_exists($product_id, $quantities)) {
                $validator->errors()->add(
                    "flex_parts.{$index}.product_id",
                    'Dit onderdeel staat er al in; verhoog het aantal in plaats van het opnieuw te kiezen.'
                );

                continue;
            }

            $quantities[$product_id] = (int) ($row['quantity'] ?? 0);
        }

        foreach ($flex_parts as $product_id => $part) {
            if (!$part->is_required || ($quantities[$product_id] ?? 0) >= 1) {
                continue;
            }

            $validator->errors()->add(
                'flex_parts',
                'Vul een aantal in voor ' . ($part->childProduct?->display_name ?? 'het verplichte onderdeel') . '.'
            );
        }
    }

    /**
     * The bundle's flex parts, keyed by the product they stand for — the key the taak
     * addresses them by, since a bundle lists a given product at most once.
     *
     * @return Collection<int, Productable>
     */
    protected function flexPartsOf(?Product $product): Collection
    {
        if (!$product?->bundle) {
            return collect();
        }

        return $product->productables
            ->where('flex_quantity', true)
            ->keyBy(fn (Productable $productable) => (int) $productable->productable_id);
    }

    /** Only an optional part of this product can be ticked; a flex one in a bundle gets an aantal instead. */
    protected function validateOptionalParts(Validator $validator, ?Product $product): void
    {
        $optional = TaskInstanceBundleService::optionalParts($product);

        foreach ($this->input('optional_parts', []) as $index => $product_id) {
            if (!$optional->has((int) $product_id)) {
                $validator->errors()->add(
                    "optional_parts.{$index}",
                    'Dit is geen optioneel onderdeel van dit product.'
                );
            }
        }
    }

    /**
     * The rows the taak keeps for its parts: the flex aantallen as filled in, and each
     * ticked optional part with the aantal the product gives it. A change that sends
     * only one of the two keeps the taak's own rows of the other, as far as they are
     * parts of the product it now has.
     *
     * @return array<int, array{product_id: int, quantity: int}>
     */
    public function partRows(): array
    {
        $product = Product::with('productables.childProduct')->find($this->input('product_id', $this->taskProductId()));
        $flex_parts = $this->flexPartsOf($product);
        $optional = TaskInstanceBundleService::optionalParts($product);
        $saved = collect($this->route('serviceordertaskinstance')?->productables ?? [])
            ->map(fn (Productable $row) => ['product_id' => (int) $row->product_id, 'quantity' => (int) $row->quantity]);

        $flex = !$this->has('flex_parts')
            ? $saved->filter(fn (array $row) => $flex_parts->has($row['product_id']))
            : collect($this->validated('flex_parts', []))
                ->map(fn (array $row) => ['product_id' => (int) $row['product_id'], 'quantity' => (int) $row['quantity']]);

        $ticked = !$this->has('optional_parts')
            ? $saved->filter(fn (array $row) => $optional->has($row['product_id']))
            : collect($this->validated('optional_parts', []))
                ->map(fn ($product_id) => (int) $product_id)
                ->unique()
                ->filter(fn (int $product_id) => $optional->has($product_id))
                ->map(fn (int $product_id) => [
                    'product_id' => $product_id,
                    'quantity' => max(1, (int) $optional->get($product_id)->quantity),
                ]);

        return $flex->concat($ticked)->values()->all();
    }

    /** The product of the taak being changed, for a change that leaves the product alone. */
    protected function taskProductId(): ?int
    {
        return $this->route('serviceordertaskinstance')?->product_id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function taskPartRules(): array
    {
        return [
            'flex_parts' => ['sometimes', 'array'],
            'flex_parts.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'flex_parts.*.quantity' => ['required', 'integer', 'min:0', 'max:999'],
            'optional_parts' => ['sometimes', 'array'],
            'optional_parts.*' => ['integer', 'distinct', 'exists:products,id'],
        ];
    }
}
