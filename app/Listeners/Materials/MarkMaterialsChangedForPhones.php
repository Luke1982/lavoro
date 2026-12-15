<?php

namespace App\Listeners\Materials;

use App\Domain\Signals\ModelChanged;
use App\Domain\Signals\Suppliers\SupplierLinkChanged;
use App\Domain\Signals\Suppliers\SupplierLinked;
use App\Domain\Signals\Suppliers\SupplierLinkSignal;
use App\Domain\Signals\Suppliers\SupplierUnlinked;
use App\Models\Material;
use App\Models\Supplier;
use Illuminate\Support\Facades\Date;

/**
 * Phones keep the material list for scanning, and fetch only the materials whose
 * `updated_at` moved since their last download (OfflineMaterials). A supplier's
 * article number and name are part of that list but not of the material's row:
 * they live in the pivot and on the supplier, where a removed link or a deleted
 * supplier leaves no date behind. This moves the date of the materials concerned.
 * Quietly, without model events: the signal itself is the history entry.
 */
class MarkMaterialsChangedForPhones
{
    public function handleLinked(SupplierLinked $signal): void
    {
        $this->linkChanged($signal);
    }

    public function handleChanged(SupplierLinkChanged $signal): void
    {
        $this->linkChanged($signal);
    }

    public function handleUnlinked(SupplierUnlinked $signal): void
    {
        $this->linkChanged($signal);
    }

    /** A supplier renamed or deleted: its name is on the article numbers of every material it supplied. */
    public function handleRecordChanged(ModelChanged $signal): void
    {
        $supplier = $signal->model;
        if (!$supplier instanceof Supplier) {
            return;
        }

        if ($signal->action === 'deleted') {
            $this->mark(collect($supplier->linkedBeforeDelete())->whereInstanceOf(Material::class)->map->getKey()->values()->all());
        } elseif ($signal->action === 'updated' && $supplier->wasChanged('name')) {
            $this->mark($supplier->materials()->pluck('materials.id')->all());
        }
    }

    private function linkChanged(SupplierLinkSignal $signal): void
    {
        if ($signal->item instanceof Material) {
            $this->mark([$signal->item->getKey()]);
        }
    }

    /**
     * @param  array<int, int>  $material_ids
     */
    private function mark(array $material_ids): void
    {
        if ($material_ids !== []) {
            Material::whereKey($material_ids)->update(['updated_at' => Date::now()]);
        }
    }
}
