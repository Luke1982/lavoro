<?php

namespace App\Domain\Vehicles;

use App\Domain\Signals\Materials\MaterialLoadedIntoVehicle;
use App\Domain\Signals\Materials\MaterialUnloadedFromVehicle;
use App\Domain\Signals\Signals;
use App\Exceptions\Refusal;
use App\Models\Material;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleStock;
use Illuminate\Support\Facades\DB;

/**
 * Materials in vehicles. The warehouse count is the material's own stock; what
 * lies in a vehicle is a VehicleStock row. Loading moves from the warehouse into
 * a vehicle, unloading back, and a booking on a werkbon takes from the vehicle of
 * whoever books it first (MateriableService). Every change of a vehicle's count
 * goes through here.
 */
class VanStock
{
    /**
     * The vehicle a booking by this person takes from: of the vehicles they
     * drive, the one with the most of this material in it. Null when none of
     * them holds any, and the booking comes out of the warehouse.
     */
    public function vehicleFor(User $user, Material $material): ?Vehicle
    {
        return VehicleStock::query()
            ->whereIn('vehicle_id', $user->vehicles()->pluck('vehicles.id'))
            ->where('material_id', $material->getKey())
            ->where('quantity', '>', 0)
            ->orderByDesc('quantity')
            ->first()
            ?->vehicle;
    }

    /** Takes as much of $wanted as the vehicle holds; null when it holds none. */
    public function take(Vehicle $vehicle, Material $material, float $wanted): ?VanStockChange
    {
        return DB::transaction(function () use ($vehicle, $material, $wanted) {
            $row = $this->row($vehicle, $material);
            $before = (float) $row->quantity;
            $taken = min($before, $wanted);

            if ($taken <= 0) {
                return null;
            }

            $row->update(['quantity' => $before - $taken]);

            return new VanStockChange($vehicle, $taken, $before, $before - $taken);
        });
    }

    public function put(Vehicle $vehicle, Material $material, float $quantity): VanStockChange
    {
        return DB::transaction(function () use ($vehicle, $material, $quantity) {
            $row = $this->row($vehicle, $material);
            $before = (float) $row->quantity;

            $row->update(['quantity' => $before + $quantity]);

            return new VanStockChange($vehicle, $quantity, $before, $before + $quantity);
        });
    }

    /** From the warehouse into the vehicle. The warehouse may go below zero, as it does when booking. */
    public function load(Vehicle $vehicle, Material $material, float $quantity): VanStockChange
    {
        return DB::transaction(function () use ($vehicle, $material, $quantity) {
            [$stock_before, $stock_after] = $material->moveStock(-$quantity);
            $van = $this->put($vehicle, $material, $quantity);

            Signals::dispatch(new MaterialLoadedIntoVehicle($material, $van, $stock_before, $stock_after));

            return $van;
        });
    }

    /** From the vehicle back into the warehouse; never more than the vehicle holds. */
    public function unload(Vehicle $vehicle, Material $material, float $quantity): VanStockChange
    {
        return DB::transaction(function () use ($vehicle, $material, $quantity) {
            $van = $this->take($vehicle, $material, $quantity);
            $held = $van?->before ?? 0.0;

            if ($held < $quantity) {
                throw new Refusal('In ' . $vehicle->name . ' ' . ($held === 1.0 ? 'ligt' : 'liggen') . ' er ' . $held . ', geen ' . $quantity . '.');
            }

            [$stock_before, $stock_after] = $material->moveStock($quantity);

            Signals::dispatch(new MaterialUnloadedFromVehicle($material, $van, $stock_before, $stock_after));

            return $van;
        });
    }

    /** The count of this material in this vehicle, locked until the move is done; made at zero the first time. */
    private function row(Vehicle $vehicle, Material $material): VehicleStock
    {
        $key = ['vehicle_id' => $vehicle->getKey(), 'material_id' => $material->getKey()];

        return VehicleStock::query()->where($key)->lockForUpdate()->first()
            ?? VehicleStock::create($key + ['quantity' => 0]);
    }
}
