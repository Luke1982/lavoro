<?php

namespace App\Actions\Quotes;

use App\Domain\Quotes\QuoteGuard;
use App\Domain\Signals\Quotes\QuotePartsPricingChanged;
use App\Domain\Signals\Signals;
use App\Enums\QuoteLineParts;
use App\Exceptions\Refusal;
use App\Models\QuoteLine;
use Illuminate\Support\Facades\DB;

/**
 * Puts the required parts under a product on a quote into its price, where they are
 * named without a price of their own, or takes them out to be priced apart. The prices
 * the parts carry stay as they are, so going back gives the same amounts. Asking for
 * what already is says nothing.
 */
class PriceQuotePartsAction
{
    public function execute(QuoteLine $line, bool $in_price): QuoteLine
    {
        QuoteGuard::editable($line->quote);

        $parts = $line->children()->where('part', QuoteLineParts::required->value)->get();

        if ($parts->isEmpty()) {
            throw new Refusal($line->description . ' heeft op deze offerte geen verplichte onderdelen.');
        }

        $changing = $parts->where('in_product_price', '!=', $in_price);

        if ($changing->isEmpty()) {
            return $line;
        }

        DB::transaction(function () use ($line, $changing, $in_price) {
            $changing->each->update(['in_product_price' => $in_price]);

            Signals::dispatch(new QuotePartsPricingChanged($line->quote, $line, $in_price));
        });

        return $line;
    }
}
