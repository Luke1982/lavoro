<?php

namespace App\Domain\Signals\Quotes;

use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteLine;

/**
 * A product was offered, with its parts and the materials the person chose to
 * offer along with it, as the lines under the product. The materials that always
 * come along are not in here yet: adding those is what a listener does when it
 * hears this.
 */
class QuoteProductAdded extends QuoteLineSignal
{
    /** @param array<int, QuoteLine> $along */
    public function __construct(
        Quote $quote,
        QuoteLine $line,
        public Product $product,
        public array $along = [],
    ) {
        parent::__construct($quote, $line);
    }

    public static function key(): string
    {
        return 'quote.product_added';
    }

    public static function label(): string
    {
        return 'Product geoffreerd';
    }

    public function activityCategory(): string
    {
        return 'created';
    }

    public function activityDescription(): ?string
    {
        $sentence = 'Product toegevoegd aan offerte ' . $this->quote->number . ': ' . self::summary($this->line);

        return $this->along === []
            ? $sentence
            : $sentence . ', met ' . self::listOf($this->along);
    }

    public function changes(): array
    {
        return array_map(
            fn (QuoteLine $line) => self::lineRow($line, added: true),
            [$this->line, ...$this->along],
        );
    }
}
