<?php

namespace App\Http\Controllers;

use App\Actions\Materials\FindMaterialsByCodeAction;
use App\Actions\Products\FindProductsByCodeAction;
use App\Http\Requests\ScanLookupRequest;
use App\Models\Material;
use App\Models\Tool;
use App\Models\Vehicle;
use App\Models\VehicleStock;
use Illuminate\Http\JsonResponse;

/**
 * The scanner behind the plus button: what a scanned code is. A product, with
 * the open tasks of this person that deliver it; and for whoever drives a
 * vehicle, the materials and tools to load or unload, with how many of each lie
 * in the vehicles they drive.
 */
class ScanController extends Controller
{
    public function lookup(ScanLookupRequest $request, FindMaterialsByCodeAction $find_materials, FindProductsByCodeAction $find_products): JsonResponse
    {
        $user = $request->user();
        $code = trim($request->validated('code'));
        $loads = $user->can('load', Vehicle::class);
        $vehicles = $loads ? $user->vehicles()->orderBy('license_plate')->get() : collect();

        $materials = $loads && $user->can('viewAny', Material::class) ? $find_materials->execute($code) : collect();
        $in_vehicles = VehicleStock::query()
            ->whereIn('vehicle_id', $vehicles->pluck('id'))
            ->whereIn('material_id', $materials->pluck('id'))
            ->get();

        $tools = $loads && $user->can('viewAny', Tool::class)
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
            'products' => $find_products->execute($code, $user),
        ]);
    }
}
