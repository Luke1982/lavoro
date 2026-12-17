<?php

namespace App\Http\Controllers;

use App\Actions\Materials\RemoveMaterialUnitAction;
use App\Actions\Materials\SaveMaterialUnitAction;
use App\Http\Requests\MaterialUnitDestroyRequest;
use App\Http\Requests\MaterialUnitStoreRequest;
use App\Http\Requests\MaterialUnitUpdateRequest;
use App\Models\Material;
use App\Models\MaterialUnit;

/** The other units a material can be booked in, on the material's page. */
class MaterialUnitController extends Controller
{
    public function store(MaterialUnitStoreRequest $request, Material $material, SaveMaterialUnitAction $save)
    {
        $save->execute($material, $request->validated());

        return back()->with('success', 'Eenheid toegevoegd.');
    }

    public function update(MaterialUnitUpdateRequest $request, Material $material, MaterialUnit $unit, SaveMaterialUnitAction $save)
    {
        $save->execute($material, $request->validated(), $unit);

        return back()->with('success', 'Eenheid bijgewerkt.');
    }

    public function destroy(MaterialUnitDestroyRequest $request, Material $material, MaterialUnit $unit, RemoveMaterialUnitAction $remove)
    {
        $remove->execute($unit);

        return back()->with('success', 'Eenheid verwijderd.');
    }
}
