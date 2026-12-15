<?php

namespace App\Actions\Materials;

use App\Domain\Offline\OfflineMaterials;
use App\Models\Material;
use App\Models\Supplier;
use Illuminate\Support\Collection;

/**
 * The materials a scanned or typed code belongs to: our own article code, the
 * manufacturer's code, or the article number a supplier sells it under. Only whole
 * codes count, so a scan never picks a material that merely contains the digits.
 *
 * A barcode reader may give a 12-digit UPC as a 13-digit EAN with a leading zero, or
 * the other way round, so both spellings are tried.
 */
class FindMaterialsByCodeAction
{
    /**
     * Each in the shape the phone keeps it in (OfflineMaterials::row), so a scan answers
     * alike from either, and without a price.
     *
     * @return Collection<int, array<string, mixed>> each with `matched_on`, the Dutch name of the field that matched
     */
    public function execute(string $code): Collection
    {
        $spellings = $this->spellings(trim($code));

        if ($spellings === []) {
            return collect();
        }

        $materials = Material::query()
            ->where(fn ($query) => $query
                ->whereIn('code', $spellings)
                ->orWhereIn('vendor_code', $spellings)
                ->orWhereHas('suppliers', fn ($suppliers) => $suppliers->whereIn('suppliables.article_number', $spellings)))
            ->with(['usageUnit:id,name', 'suppliers:id,name'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->limit(25)
            ->get();

        $wanted = array_map('mb_strtolower', $spellings);

        return $materials->map(fn (Material $material) => OfflineMaterials::row($material) + [
            'matched_on' => $this->matchedOn($material, $wanted),
        ]);
    }

    /**
     * @param  array<int, string>  $wanted  the spellings in lower case
     */
    private function matchedOn(Material $material, array $wanted): string
    {
        $matches = fn (?string $value) => $value !== null && in_array(mb_strtolower($value), $wanted, true);

        if ($matches($material->code)) {
            return 'Artikelcode';
        }

        if ($matches($material->vendor_code)) {
            return 'Leverancierscode';
        }

        $supplier = $material->suppliers->first(fn (Supplier $supplier) => $matches($supplier->pivot->article_number));

        return 'Artikelnummer bij ' . ($supplier?->name ?? 'leverancier');
    }

    /**
     * @return array<int, string>
     */
    private function spellings(string $code): array
    {
        if ($code === '') {
            return [];
        }

        $spellings = [$code];

        if (preg_match('/^\d{12}$/', $code)) {
            $spellings[] = '0' . $code;
        }

        if (preg_match('/^0\d{12}$/', $code)) {
            $spellings[] = substr($code, 1);
        }

        return $spellings;
    }
}
