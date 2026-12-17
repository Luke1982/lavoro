<?php

namespace App\Domain\Offline;

use App\Models\Material;
use App\Models\MaterialUnit;
use App\Models\Supplier;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * The material list as a phone keeps it, so a scanned code is found on the phone
 * itself, with or without internet: per material only what finding and picking it
 * needs (the codes, the name, the unit and the stock), never a price.
 *
 * Without `since` it is the whole list. With `since` it is what changed from then
 * on, plus the ids of every material there is, so the phone also drops what was
 * deleted. A supplier's article number changing touches its material
 * (TouchMaterialWhenItsSupplierLinkChanges), so that comes along too. The window
 * starts a few minutes before `since`, for a save that was still being made when
 * the last list was put together.
 */
class OfflineMaterials
{
    private const OVERLAP_MINUTES = 5;

    /**
     * @return array{synced_at: string, full: bool, materials: list<array<string, mixed>>, ids: ?list<int>}
     */
    public static function since(?CarbonInterface $since): array
    {
        $synced_at = Date::now()->startOfSecond();
        $materials = [];

        Material::query()
            ->when($since, fn ($query) => $query->where('updated_at', '>=', $since->copy()->subMinutes(self::OVERLAP_MINUTES)))
            ->with(['usageUnit:id,name', 'suppliers:id,name', 'units'])
            ->select(['id', 'name', 'code', 'vendor_code', 'stock', 'is_active', 'is_service', 'material_usage_unit_id'])
            ->lazyById(2000)
            ->each(function (Material $material) use (&$materials): void {
                $materials[] = self::row($material);
            });

        return [
            'synced_at' => $synced_at->toIso8601String(),
            'full' => $since === null,
            'materials' => $materials,
            'ids' => $since ? Material::query()->orderBy('id')->pluck('id')->all() : null,
        ];
    }

    /**
     * One material as the phone keeps it, and as the scanner shows it when the
     * server is asked instead (FindMaterialsByCodeAction). Needs `usageUnit` and
     * `suppliers` loaded.
     *
     * @return array<string, mixed>
     */
    public static function row(Material $material): array
    {
        return [
            'id' => $material->id,
            'name' => $material->name,
            'code' => $material->code,
            'vendor_code' => $material->vendor_code,
            'stock' => $material->stock,
            'is_active' => $material->is_active,
            'is_service' => $material->is_service,
            'usage_unit' => $material->usageUnit ? ['id' => $material->usageUnit->id, 'name' => $material->usageUnit->name] : null,
            'units' => $material->units
                ->map(fn (MaterialUnit $unit) => [
                    'id' => $unit->id,
                    'material_usage_unit_id' => $unit->material_usage_unit_id,
                    'factor' => $unit->factor,
                    'name' => $unit->name,
                ])
                ->values()
                ->all(),
            'article_numbers' => $material->suppliers
                ->filter(fn (Supplier $supplier) => filled($supplier->pivot->article_number))
                ->map(fn (Supplier $supplier) => ['supplier' => $supplier->name, 'number' => $supplier->pivot->article_number])
                ->values()
                ->all(),
        ];
    }
}
