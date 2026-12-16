<?php

namespace App\Support;

use App\Models\Supplier;
use Illuminate\Support\Collection;

/**
 * A code as a scanner reads it, in every spelling it may stand for. A barcode
 * reader may give a 12-digit UPC as a 13-digit EAN with a leading zero, or the
 * other way round, so both are tried. Only whole codes count, in any case. The
 * phone does the same (Offline/codes.js).
 */
final class ScannedCode
{
    /** @var array<int, string> the spellings in lower case */
    private array $wanted;

    /** @param  array<int, string>  $spellings */
    private function __construct(public readonly array $spellings)
    {
        $this->wanted = array_map('mb_strtolower', $spellings);
    }

    public static function read(string $code): self
    {
        $code = trim($code);

        if ($code === '') {
            return new self([]);
        }

        $spellings = [$code];

        if (preg_match('/^\d{12}$/', $code)) {
            $spellings[] = '0' . $code;
        }

        if (preg_match('/^0\d{12}$/', $code)) {
            $spellings[] = substr($code, 1);
        }

        return new self($spellings);
    }

    public function is(?string $value): bool
    {
        return $value !== null && in_array(mb_strtolower(trim($value)), $this->wanted, true);
    }

    /**
     * Which code of a record this is, in words: the first of its own codes that
     * matches, else the supplier whose article number it is.
     *
     * @param  array<string, ?string>  $own_codes  the record's own codes by their Dutch name
     * @param  Collection<int, Supplier>  $suppliers  with the pivot's `article_number`
     */
    public function matchedOn(array $own_codes, Collection $suppliers): string
    {
        foreach ($own_codes as $name => $value) {
            if ($this->is($value)) {
                return $name;
            }
        }

        $supplier = $suppliers->first(fn (Supplier $supplier) => $this->is($supplier->pivot->article_number));

        return 'Artikelnummer bij ' . ($supplier?->name ?? 'leverancier');
    }
}
