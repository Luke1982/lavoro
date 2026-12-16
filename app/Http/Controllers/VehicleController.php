<?php

namespace App\Http\Controllers;

use App\Domain\Vehicles\LicensePlate;
use App\Domain\Vehicles\VehicleCatalog;
use App\Http\Requests\VehicleDestroyRequest;
use App\Http\Requests\VehicleReadRequest;
use App\Http\Requests\VehicleStoreRequest;
use App\Http\Requests\VehicleUpdateRequest;
use App\Models\AssistantFilter;
use App\Models\Tool;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleStock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class VehicleController extends Controller
{
    public function index(VehicleReadRequest $request)
    {
        $search = $request->input('search');
        $plate = LicensePlate::bare($search ?? '');

        $vehicles = Vehicle::query()
            ->with(['drivers' => fn ($query) => $query->withoutSuperAdmins()->select('users.id', 'users.name')])
            ->withCount('tools')
            ->when($search !== null && $search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->when($plate !== '', fn ($q) => $q->whereRaw("REPLACE(license_plate, '-', '') like ?", ['%' . $plate . '%']))
                ->orWhere('brand', 'like', "%{$search}%")
                ->orWhere('model', 'like', "%{$search}%")
                ->orWhereHas('drivers', fn ($drivers) => $drivers->where('users.name', 'like', "%{$search}%"))))
            ->tap(AssistantFilter::from($request))
            ->orderBy('brand')
            ->orderBy('model')
            ->orderBy('license_plate')
            ->paginate(25)
            ->withQueryString();

        return inertia('Vehicles/IndexPage', [
            'vehicles' => $vehicles,
            'catalog' => $request->user()->can('create', Vehicle::class) ? VehicleCatalog::options() : [],
            'users' => $request->user()->can('create', Vehicle::class) ? $this->drivable() : [],
        ]);
    }

    public function show(VehicleReadRequest $request, Vehicle $vehicle)
    {
        $user = $request->user();
        $may_update = $user->can('update', $vehicle);

        $vehicle->load([
            'drivers' => fn ($query) => $query->withoutSuperAdmins()->select('users.id', 'users.name'),
            'activities' => fn ($query) => $query->visibleTo($user)
                ->with(['user:id,name', 'fieldChanges'])
                ->orderByDesc('activityables.created_at'),
        ]);

        return inertia('Vehicles/ShowPage', [
            'vehicle' => $vehicle,
            'tools' => $user->can('viewAny', Tool::class)
                ? $vehicle->tools()->orderBy('name')->get(['id', 'name', 'model', 'code', 'next_service_date', 'vehicle_id'])
                : null,
            'otherTools' => $user->can('updateAny', Tool::class)
                ? Tool::query()
                    ->where(fn ($query) => $query->whereNull('vehicle_id')->orWhere('vehicle_id', '!=', $vehicle->id))
                    ->orderBy('name')
                    ->get(['id', 'name', 'code'])
                    ->map(fn (Tool $tool) => ['id' => $tool->id, 'name' => $tool->name . ' (' . $tool->code . ')'])
                : [],
            'materials' => $user->can('viewAny', VehicleStock::class)
                ? $vehicle->stock()->where('quantity', '>', 0)->with('material.usageUnit')->get()
                    ->map(fn (VehicleStock $stock) => [
                        'id' => $stock->material_id,
                        'name' => $stock->material->name,
                        'code' => $stock->material->code,
                        'quantity' => (float) $stock->quantity,
                        'unit' => $stock->material->usageUnit?->name,
                    ])->sortBy('name')->values()
                : null,
            'catalog' => $may_update ? VehicleCatalog::options() : [],
            'users' => $may_update ? $this->drivable() : [],
        ]);
    }

    public function store(VehicleStoreRequest $request)
    {
        $vehicle = DB::transaction(function () use ($request) {
            $vehicle = Vehicle::create(Arr::except($request->validated(), 'driver_ids'));
            $vehicle->syncDrivers($request->validated('driver_ids') ?? []);

            return $vehicle;
        });

        return redirect()->route('vehicles.show', $vehicle)->with('success', 'Voertuig aangemaakt.');
    }

    public function update(VehicleUpdateRequest $request, Vehicle $vehicle)
    {
        DB::transaction(function () use ($request, $vehicle) {
            $vehicle->update(Arr::except($request->validated(), 'driver_ids'));

            if ($request->has('driver_ids')) {
                $vehicle->syncDrivers($request->validated('driver_ids') ?? []);
            }
        });

        return redirect()->back()->with('success', 'Voertuig bijgewerkt.');
    }

    public function destroy(VehicleDestroyRequest $request, Vehicle $vehicle)
    {
        $vehicle->delete();

        return redirect()->route('vehicles.index')->with('success', 'Voertuig verwijderd.');
    }

    /**
     * The people a vehicle can be handed to.
     *
     * @return Collection<int, User>
     */
    private function drivable(): Collection
    {
        return User::query()->withoutSuperAdmins()->orderBy('name')->get(['users.id', 'users.name']);
    }
}
