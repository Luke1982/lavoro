<?php

namespace App\Actions\Quotes;

use App\Domain\Products\QuoteMaterials;
use App\Domain\Quotes\QuoteGuard;
use App\Domain\Quotes\QuoteLineDrafts;
use App\Domain\Quotes\QuoteParts;
use App\Domain\Signals\Quotes\QuoteProductAdded;
use App\Domain\Signals\Signals;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteLine;
use Illuminate\Support\Facades\DB;

/**
 * Offers a product, with its parts and the materials the person chose in the
 * question that came up: the required parts, in or outside the product's price
 * (QuoteParts), the parts settled on the sale in the number given, and the
 * materials set to be asked or suggested, each in the quantity they gave. A
 * choice of a material that is not asked about is ignored; the request has
 * already refused one that is not this product's.
 *
 * The materials that always come along are not added here. Announcing the
 * product is enough: AddStandardMaterialsToQuotedProduct hears it and adds them,
 * so however a product reaches a quote, its standard materials follow.
 */
class AddProductToQuoteAction
{
    /**
     * @param  array<int, array{default_id: int, quantity: float|int|string}>  $chosen
     * @param  bool  $optional  offered as an option the customer may take
     * @param  array<int, array{part_id: int, quantity: int|string}>  $parts  the parts settled on the sale
     * @param  bool  $parts_in_price  whether the required parts are in the product's price
     */
    public function execute(
        Quote $quote,
        Product $product,
        float $quantity,
        array $chosen = [],
        bool $optional = false,
        array $parts = [],
        bool $parts_in_price = false,
    ): QuoteLine {
        QuoteGuard::editable($quote);

        return DB::transaction(function () use ($quote, $product, $quantity, $chosen, $optional, $parts, $parts_in_price) {
            $line = $quote->addLine([
                ...QuoteLineDrafts::forProduct($quote, $product, $quantity),
                'is_optional' => $optional,
            ]);
            $along = QuoteParts::addTo($line, $product, $quantity, $parts, $parts_in_price);
            $defaults = QuoteMaterials::of($product)->keyBy('id');

            foreach ($chosen as $choice) {
                $default = $defaults->get($choice['default_id']);

                if ($default?->prompt->isAsked()) {
                    $along[] = $line->addChild(
                        QuoteLineDrafts::forMaterial($quote, $default->material, (float) $choice['quantity'], $default->materialUnit())
                    );
                }
            }

            Signals::dispatch(new QuoteProductAdded($quote, $line, $product, $along));

            return $line;
        });
    }
}
