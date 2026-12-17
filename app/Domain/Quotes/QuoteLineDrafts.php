<?php

namespace App\Domain\Quotes;

use App\Domain\Products\QuoteMaterials;
use App\Enums\DefaultMaterialPrompts;
use App\Enums\QuoteLineKinds;
use App\Models\Material;
use App\Models\MaterialUnit;
use App\Models\Product;
use App\Models\Productable;
use App\Models\Quote;

/**
 * What a line copies from the catalogue at the moment it is offered: the name,
 * the description under it, the prices. The quote keeps that copy: a catalogue
 * price changed later does not change a quote the customer already holds. The
 * VAT is the rate the quote starts its lines with.
 */
final class QuoteLineDrafts
{
    /** @return array<string, mixed> */
    public static function forProduct(Quote $quote, Product $product, float $quantity): array
    {
        $product->loadMissing('brand');

        return [
            'kind' => QuoteLineKinds::product->value,
            'item_type' => Product::class,
            'item_id' => $product->id,
            'description' => $product->display_name ?? ('Product ' . $product->id),
            'details' => $product->description,
            'quantity' => $quantity,
            'unit' => 'stuk',
            'unit_price' => (float) ($product->retail_price ?? 0),
            'cost_price' => $product->purchase_price !== null ? (float) $product->purchase_price : null,
            'vat_percent' => $quote->default_vat_percent,
        ];
    }

    /**
     * The materials a product always brings onto a quote, for this many of it:
     * the standard quantity for every unit offered. One rule for the quote
     * itself and for a proposal showing what the quote will hold, from
     * wherever the product's quote materials come (QuoteMaterials).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function standardMaterialsFor(Quote $quote, Product $product, float $quantity): array
    {
        return QuoteMaterials::of($product)
            ->filter(fn (Productable $default) => $default->prompt === DefaultMaterialPrompts::always)
            ->map(fn (Productable $default) => self::forMaterial(
                $quote,
                $default->material,
                round($default->quantity * $quantity, 2),
                $default->materialUnit(),
            ))
            ->values()
            ->all();
    }

    /**
     * A material in its own usage unit, or in one of its other units with that
     * unit's price and as many times the cost price as it holds; a unit that does
     * not say what it holds has no cost price to go by.
     *
     * @return array<string, mixed>
     */
    public static function forMaterial(Quote $quote, Material $material, float $quantity, ?MaterialUnit $unit = null): array
    {
        $material->loadMissing('usageUnit');
        $factor = $unit ? $unit->factor : 1.0;

        return [
            'kind' => QuoteLineKinds::material->value,
            'item_type' => Material::class,
            'item_id' => $material->id,
            'description' => $material->name,
            'details' => $material->description,
            'quantity' => $quantity,
            'unit' => $unit?->name ?? $material->usageUnit?->name,
            'material_unit_id' => $unit?->id,
            'unit_price' => $unit?->salePrice() ?? (float) ($material->price ?? 0),
            'cost_price' => $material->cost_price !== null && $factor !== null ? round((float) $material->cost_price * $factor, 2) : null,
            'vat_percent' => $quote->default_vat_percent,
        ];
    }
}
