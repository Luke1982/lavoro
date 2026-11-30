<?php

namespace App\Domain\Letterhead\Documents;

use App\Domain\Letterhead\Letterhead;
use App\Domain\Letterhead\LetterheadKind;
use App\Domain\Quotes\QuoteForCustomer;
use App\Models\Quote;
use Illuminate\Support\Carbon;

/**
 * The quote as a PDF, read from what the customer receives: a version as it
 * was sent. The company too is filled in as that version kept it, so an old
 * quote keeps the address it went out with.
 */
final class QuoteSheet implements LetterheadDocument
{
    /** @param  array<string, mixed>  $document  a completed snapshot */
    public function __construct(private array $document) {}

    public static function kind(): LetterheadKind
    {
        return LetterheadKind::quote;
    }

    public static function placeholders(): array
    {
        return [
            'quote_number' => 'Offertenummer',
            'quote_version' => 'Versie',
            'quote_date' => 'Offertedatum',
            'quote_valid_until' => 'Geldig tot en met',
            'quote_location' => 'Locatie',
            'customer_name' => 'Klant',
            'customer_contact' => 'Contactpersoon',
            'customer_lines' => 'T.a.v. en adres van de klant onder elkaar',
        ];
    }

    public static function sample(): ?self
    {
        $quote = Quote::query()->latest('id')->first();

        return $quote ? new self(QuoteForCustomer::complete(QuoteForCustomer::of($quote))) : null;
    }

    public function values(): array
    {
        $quote = $this->document['quote'];
        $date = fn (?string $value) => $value ? Carbon::parse($value)->format('d-m-Y') : null;

        return [
            ...Letterhead::companyValues($this->document['seller'] ?? []),
            'quote_number' => $quote['number'],
            'quote_version' => (string) $quote['version'],
            'quote_date' => $date($quote['quote_date']),
            'quote_valid_until' => $date($quote['valid_until']),
            'quote_location' => $quote['location'] ?? null,
            'customer_name' => $quote['customer'],
            'customer_contact' => $quote['contact'],
            'customer_lines' => implode("\n", array_filter([
                $quote['contact'] ? 't.a.v. ' . $quote['contact'] : null,
                ...($quote['address'] ?? []),
            ])) ?: null,
        ];
    }
}
