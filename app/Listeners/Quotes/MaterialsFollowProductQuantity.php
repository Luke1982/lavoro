<?php

namespace App\Listeners\Quotes;

use App\Domain\Products\QuoteMaterials;
use App\Domain\Quotes\QuoteParts;
use App\Domain\Signals\Quotes\QuoteLineChanged;
use App\Domain\Signals\Quotes\StandardMaterialsFollowedProduct;
use App\Domain\Signals\Signals;
use App\Models\Materiable;
use App\Models\Material;
use App\Models\Product;

/**
 * Three units instead of two means three brackets instead of two. When the
 * quantity of a product changes, every material and part under it that still
 * holds the standard quantity for the old number moves to the standard for the
 * new one.
 *
 * A line somebody set by hand is left alone: if they changed the piping to
 * 12 metres, they meant 12 metres.
 */
class MaterialsFollowProductQuantity
{
    public function handle(QuoteLineChanged $signal): void
    {
        $product = array_key_exists('quantity', $signal->fields) ? $signal->line->item : null;

        if (!$product instanceof Product) {
            return;
        }

        [$before, $after] = array_map('floatval', $signal->fields['quantity']);
        $per_unit = [
            Material::class => QuoteMaterials::of($product)->mapWithKeys(fn (Materiable $default) => [$default->material_id => $default->quantity]),
            Product::class => QuoteParts::perUnitByProduct($product),
        ];
        $followed = [];

        foreach ($signal->line->children()->whereIn('item_type', array_keys($per_unit))->get() as $child) {
            $standard = $per_unit[$child->item_type]->get($child->item_id);

            if ($standard === null || abs($child->quantity - round($standard * $before, 2)) > 0.001) {
                continue;
            }

            $followed[] = ['line' => $child, 'before' => $child->quantity, 'after' => round($standard * $after, 2)];
            $child->update(['quantity' => round($standard * $after, 2)]);
        }

        if ($followed !== []) {
            Signals::dispatch(new StandardMaterialsFollowedProduct($signal->quote, $signal->line, $followed));
        }
    }
}
