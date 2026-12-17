<?php

namespace App\Actions\Materials;

use App\Domain\Signals\Materials\MaterialUnitRemoved;
use App\Domain\Signals\Signals;
use App\Models\MaterialUnit;

/** A material can no longer be booked in one of its other units. */
class RemoveMaterialUnitAction
{
    public function execute(MaterialUnit $unit): void
    {
        $unit->loadMissing(['material', 'usageUnit']);
        $name = (string) $unit->name;

        $unit->delete();

        Signals::dispatch(new MaterialUnitRemoved($unit->material, $name));
    }
}
