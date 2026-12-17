<?php

namespace App\Actions\Materials;

use App\Domain\Offline\OfflineMaterials;
use App\Models\Material;
use App\Support\ScannedCode;
use Illuminate\Support\Collection;

/**
 * The materials a scanned or typed code belongs to: our own article code, the
 * manufacturer's code, or the article number a supplier sells it under. Only whole
 * codes count, so a scan never picks a material that merely contains the digits, in
 * every spelling a scanner may give (ScannedCode).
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
        $scanned = ScannedCode::read($code);

        if ($scanned->spellings === []) {
            return collect();
        }

        return Material::query()
            ->where(fn ($query) => $query
                ->whereIn('code', $scanned->spellings)
                ->orWhereIn('vendor_code', $scanned->spellings)
                ->orWhereHas('suppliers', fn ($suppliers) => $suppliers->whereIn('suppliables.article_number', $scanned->spellings)))
            ->with(['usageUnit:id,name', 'suppliers:id,name', 'units'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->limit(25)
            ->get()
            ->map(fn (Material $material) => OfflineMaterials::row($material) + [
                'matched_on' => $scanned->matchedOn(['Artikelcode' => $material->code, 'Leverancierscode' => $material->vendor_code], $material->suppliers),
            ]);
    }
}
