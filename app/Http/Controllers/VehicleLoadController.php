<?php

namespace App\Http\Controllers;

use App\Domain\Vehicles\VanStock;
use App\Exceptions\Refusal;
use App\Http\Requests\VehicleMaterialMoveRequest;
use App\Http\Requests\VehicleToolMoveRequest;
use App\Models\Material;
use App\Models\MaterialUnit;
use App\Models\Tool;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Materials and tools between the warehouse and a vehicle, for whoever drives
 * it: the scanner behind the plus button moves here what it found
 * (ScanController).
 */
class VehicleLoadController extends Controller
{
    public function moveMaterial(VehicleMaterialMoveRequest $request, Vehicle $vehicle, Material $material, VanStock $van_stock): JsonResponse|RedirectResponse
    {
        $quantity = (float) $request->validated('quantity');
        $unit = $material->unitOf($request->validated('material_unit_id'));
        $own_units = $quantity * MaterialUnit::stockFactorOf($unit);
        $loading = $request->validated('direction') === 'in';

        $van = $loading
            ? $van_stock->load($vehicle, $material, $own_units)
            : $van_stock->unload($vehicle, $material, $own_units);

        $message = ($loading ? 'Ingeladen in ' : 'Uitgeladen uit ') . $vehicle->name . ': ' . $quantity . ' '
            . ($unit ? $unit->name . ' ' : '× ') . $material->name . '.';

        return $this->moved($request, $message, ['stock' => (float) $material->stock, 'in_vehicle' => $van->after]);
    }

    public function moveTool(VehicleToolMoveRequest $request, Vehicle $vehicle, Tool $tool): JsonResponse|RedirectResponse
    {
        $loading = $request->validated('direction') === 'in';

        if (!$loading && !$tool->vehicle()->is($vehicle)) {
            throw new Refusal($tool->name . ' ligt niet in ' . $vehicle->name . '.');
        }

        $tool->update(['vehicle_id' => $loading ? $vehicle->id : null]);

        $message = $loading
            ? $tool->name . ' ligt nu in ' . $vehicle->name . '.'
            : $tool->name . ' is terug in het magazijn.';

        return $this->moved($request, $message, ['vehicle_id' => $tool->vehicle_id]);
    }

    /** The scanner and the assistant ask for JSON and read the message; a screen goes back with it. */
    private function moved(Request $request, string $message, array $state): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message] + $state)
            : redirect()->back()->with('success', $message);
    }
}
