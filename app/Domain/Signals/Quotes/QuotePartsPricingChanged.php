<?php

namespace App\Domain\Signals\Quotes;

use App\Models\Quote;
use App\Models\QuoteLine;

/**
 * The required parts under a product on a quote went into the product's price, named
 * without a price of their own, or came out of it to be priced apart again. The line is
 * the product.
 */
class QuotePartsPricingChanged extends QuoteLineSignal
{
    public function __construct(Quote $quote, QuoteLine $line, public bool $in_price)
    {
        parent::__construct($quote, $line);
    }

    public static function key(): string
    {
        return 'quote.parts_pricing_changed';
    }

    public static function label(): string
    {
        return 'Prijs verplichte onderdelen aangepast';
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function activityDescription(): ?string
    {
        return $this->in_price
            ? 'De verplichte onderdelen van ' . $this->line->description . ' zitten op offerte ' . $this->quote->number
                . ' in de prijs van het product'
            : 'De verplichte onderdelen van ' . $this->line->description . ' hebben op offerte ' . $this->quote->number
                . ' weer een eigen prijs';
    }

    public function changes(): array
    {
        return [[
            'field' => 'in_product_price',
            'label' => 'Verplichte onderdelen (' . $this->line->description . ')',
            'old_value' => !$this->in_price,
            'new_value' => $this->in_price,
            'old_label' => $this->in_price ? 'Apart geprijsd' : 'In de prijs',
            'new_label' => $this->in_price ? 'In de prijs' : 'Apart geprijsd',
        ]];
    }
}
