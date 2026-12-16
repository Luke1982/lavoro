<?php

namespace App\Listeners;

use App\Domain\Signals\ModelChanged;
use App\Domain\Signals\Suppliers\SupplierLinkChanged;
use App\Domain\Signals\Suppliers\SupplierLinked;
use App\Domain\Signals\Suppliers\SupplierUnlinked;
use App\Models\Material;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Phones keep the materials and products for scanning, and fetch only those
 * whose `updated_at` moved since their last download (OfflineMaterials,
 * OfflineProducts). A supplier's article number and name are part of those
 * lists but not of the record's row: they live in the pivot and on the
 * supplier, where a removed link or a deleted supplier leaves no date behind.
 * This moves the date of the records concerned. Quietly, without model events:
 * the signal itself is the history entry.
 */
class MarkScannedCodesChangedForPhones
{
    public function handleLinked(SupplierLinked $signal): void
    {
        $this->mark([$signal->item]);
    }

    public function handleChanged(SupplierLinkChanged $signal): void
    {
        $this->mark([$signal->item]);
    }

    public function handleUnlinked(SupplierUnlinked $signal): void
    {
        $this->mark([$signal->item]);
    }

    /** A supplier renamed or deleted: its name is on the article numbers of everything it supplied. */
    public function handleRecordChanged(ModelChanged $signal): void
    {
        $supplier = $signal->model;
        if (!$supplier instanceof Supplier) {
            return;
        }

        if ($signal->action === 'deleted') {
            $this->mark($supplier->linkedBeforeDelete());
        } elseif ($signal->action === 'updated' && $supplier->wasChanged('name')) {
            $this->mark([...$supplier->materials()->get(['materials.id']), ...$supplier->products()->get(['products.id'])]);
        }
    }

    /**
     * The materials and products among these records; anything else a supplier
     * links to is not kept on a phone.
     *
     * @param  iterable<Model>  $records
     */
    private function mark(iterable $records): void
    {
        $records = collect($records);
        $material_ids = $records->whereInstanceOf(Material::class)->map->getKey()->all();
        $product_ids = $records->whereInstanceOf(Product::class)->map->getKey()->all();

        if ($material_ids !== []) {
            Material::query()->whereKey($material_ids)->update(['updated_at' => Date::now()]);
        }

        if ($product_ids !== []) {
            Product::query()->whereKey($product_ids)->update(['updated_at' => Date::now()]);
        }
    }
}
