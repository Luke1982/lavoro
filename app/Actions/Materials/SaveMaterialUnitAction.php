<?php

namespace App\Actions\Materials;

use App\Domain\Signals\Materials\MaterialUnitSet;
use App\Domain\Signals\Signals;
use App\Models\Material;
use App\Models\MaterialUnit;
use App\Support\PendingChanges;

/**
 * Lets a material be booked in another unit, or changes how many of its own unit
 * that holds or what it sells for. A save that changes nothing says nothing.
 * Lines already booked keep the count they were booked with.
 */
class SaveMaterialUnitAction
{
    private const FIELDS = ['factor', 'price'];

    /** @param array{material_usage_unit_id?: int, factor?: float|int|string|null, price?: float|int|string|null} $data the validated fields */
    public function execute(Material $material, array $data, ?MaterialUnit $unit = null): MaterialUnit
    {
        $unit ??= new MaterialUnit([
            'material_id' => $material->id,
            'material_usage_unit_id' => $data['material_usage_unit_id'],
        ]);
        $is_new = !$unit->exists;

        $unit->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        $fields = PendingChanges::of($unit, self::FIELDS);

        if ($fields === [] && !$is_new) {
            return $unit;
        }

        $unit->save();

        Signals::dispatch(new MaterialUnitSet($material->loadMissing('usageUnit'), $unit->load('usageUnit'), $is_new, $fields));

        return $unit;
    }
}
