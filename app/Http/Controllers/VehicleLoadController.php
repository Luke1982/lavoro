<?php

namespace App\Http\Controllers;

use App\Actions\Materials\FindMaterialsByCodeAction;
use App\Domain\Vehicles\VanStock;
use App\Exceptions\Refusal;
use App\Http\Requests\VehicleLoadLookupRequest;
use App\Http\Requests\VehicleMaterialMoveRequest;
use App\Http\Requests\VehicleToolMoveRequest;
use App\Models\Material;
use App\Models\Tool;
use App\Models\Vehicle;
use App\Models\VehicleStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Materials and tools between the warehouse and a vehicle, for whoever drives
 * it: the scanner behind the plus button looks a code up here and moves what it
 * found.
 */
class VehicleLoadController extends Controller
{
    /**
     * What a scanned code is: the materials with that code and how many of each
     * lie in the vehicles this person drives, and the tool with that code. With
     * those vehicles, to choose from when there are several.
     */
    public function lookup(VehicleLoadLookupRequest $request, FindMaterialsByCodeAction $find_materials): JsonResponse
    {
        $user = $request->user();
        $code = trim($request->validated('code'));
        $vehicles = $user->vehicles()->orderBy('license_plate')->get();

        $materials = $user->can('viewAny', Material::class) ? $find_materials->execute($code) : collect();
        $in_vehicles = VehicleStock::query()
            ->whereIn('vehicle_id', $vehicles->modelKeys())
            ->whereIn('material_id', $materials->pluck('id'))
            ->get();

        $tools = $user->can('viewAny', Tool::class)
            ? Tool::query()->with('vehicle')->where('code', Tool::codeIn($code))->get()
            : collect();

        return response()->json([
            'vehicles' => $vehicles->map(fn (Vehicle $vehicle) => ['id' => $vehicle->id, 'name' => $vehicle->name]),
            'materials' => $materials->map(fn (array $material) => $material + [
                'in_vehicles' => $in_vehicles->where('material_id', $material['id'])
                    ->mapWithKeys(fn (VehicleStock $stock) => [$stock->vehicle_id => (float) $stock->quantity])
                    ->all(),
            ]),
            'tools' => $tools->map(fn (Tool $tool) => [
                'id' => $tool->id,
                'name' => $tool->name,
                'code' => $tool->code,
                'vehicle_id' => $tool->vehicle_id,
                'vehicle_name' => $tool->vehicle?->name,
            ]),
        ]);
    }

    public function moveMaterial(VehicleMaterialMoveRequest $request, Vehicle $vehicle, Material $material, VanStock $van_stock): JsonResponse|RedirectResponse
    {
        $quantity = (float) $request->validated('quantity');
        $loading = $request->validated('direction') === 'in';

        $van = $loading
            ? $van_stock->load($vehicle, $material, $quantity)
            : $van_stock->unload($vehicle, $material, $quantity);

        $message = ($loading ? 'Ingeladen in ' : 'Uitgeladen uit ') . $vehicle->name . ': ' . $quantity . ' × ' . $material->name . '.';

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
