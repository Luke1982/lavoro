<?php

namespace App\Http\Controllers;

use App\Http\Requests\MeasurementUnits\MeasurementUnitDestroyRequest;
use App\Http\Requests\MeasurementUnits\MeasurementUnitReadRequest;
use App\Http\Requests\MeasurementUnits\MeasurementUnitStoreUpdateRequest;
use App\Models\MeasurementUnit;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Eenheden: the units numeric keurpunten read in, kept under Keurpunten. */
class MeasurementUnitController extends Controller
{
    public function index(MeasurementUnitReadRequest $request): Response
    {
        $user = $request->user();

        return inertia('MeasurementUnits/IndexPage', [
            'units' => MeasurementUnit::withCount('serviceChecks')->orderBy('symbol')->get(),
            'canCreate' => $user->can('create', MeasurementUnit::class),
            'canUpdate' => $user->can('update', MeasurementUnit::class),
            'canDelete' => $user->can('delete', MeasurementUnit::class),
        ]);
    }

    public function store(MeasurementUnitStoreUpdateRequest $request): RedirectResponse
    {
        MeasurementUnit::create($request->validated());

        return redirect()->back()->with('success', 'Eenheid toegevoegd');
    }

    public function update(MeasurementUnitStoreUpdateRequest $request, MeasurementUnit $measurementunit): RedirectResponse
    {
        $measurementunit->update($request->validated());

        return redirect()->back()->with('success', 'Eenheid bijgewerkt');
    }

    public function destroy(MeasurementUnitDestroyRequest $request, MeasurementUnit $measurementunit): RedirectResponse
    {
        $measurementunit->delete();

        return redirect()->back()->with('success', 'Eenheid verwijderd');
    }
}
