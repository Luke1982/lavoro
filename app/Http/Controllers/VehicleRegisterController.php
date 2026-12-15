<?php

namespace App\Http\Controllers;

use App\Actions\Vehicles\FillVehicleFromRegister;
use App\Domain\Integrations\IntegrationUnavailable;
use App\Exceptions\Refusal;
use App\Http\Requests\VehicleRegisterFetchRequest;
use App\Http\Requests\VehicleRegisterLookupRequest;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;

class VehicleRegisterController extends Controller
{
    /** Brand, model and APK date again from the RDW: after an APK, the new date. */
    public function fetch(VehicleRegisterFetchRequest $request, Vehicle $vehicle, FillVehicleFromRegister $fill)
    {
        if ($vehicle->license_plate === null) {
            throw new Refusal('Dit voertuig heeft geen kenteken om bij de RDW op te zoeken.');
        }

        if (!$fill->handle($vehicle, replace: true)) {
            throw new Refusal('De RDW kent kenteken ' . $vehicle->license_plate . ' niet.');
        }

        return redirect()->back()->with('success', 'Gegevens opgehaald bij de RDW.');
    }

    /**
     * What the RDW knows of a plate that is still being typed. Nothing is saved:
     * the drawer fills in what was left empty, and the person decides.
     */
    public function lookup(VehicleRegisterLookupRequest $request, FillVehicleFromRegister $fill): JsonResponse
    {
        try {
            $values = $fill->valuesFor($request->validated('license_plate'));
        } catch (IntegrationUnavailable) {
            return response()->json(['found' => false, 'unavailable' => true]);
        }

        return response()->json(['found' => $values !== null, ...($values ?? [])]);
    }
}
