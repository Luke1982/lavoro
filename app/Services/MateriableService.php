<?php

namespace App\Services;

use App\Domain\Signals\Materials\MaterialStockRestored;
use App\Domain\Signals\ServiceOrders\FreeformMaterialAdded;
use App\Domain\Signals\ServiceOrders\FreeformMaterialQuantityChanged;
use App\Domain\Signals\ServiceOrders\FreeformMaterialRemoved;
use App\Domain\Signals\ServiceOrders\FreeformMaterialRenamed;
use App\Domain\Signals\ServiceOrders\FreeformMaterialUnforeseenFlagChanged;
use App\Domain\Signals\ServiceOrders\MaterialAttachedToOrder;
use App\Domain\Signals\ServiceOrders\MaterialDetachedFromOrder;
use App\Domain\Signals\ServiceOrders\MaterialQuantityChanged;
use App\Domain\Signals\ServiceOrders\MaterialUnforeseenFlagChanged;
use App\Domain\Signals\Signals;
use App\Domain\Vehicles\StockMovement;
use App\Domain\Vehicles\VanStock;
use App\Domain\Vehicles\VanStockChange;
use App\Exceptions\Refusal;
use App\Models\FreeformMaterial;
use App\Models\Material;
use App\Models\MaterialUnit;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderTaskInstance;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Booking a material against an owner moves stock and writes activity, so every path that
 * touches the materiables pivot goes through here rather than the relation.
 *
 * The owner is anything using HasMaterials. Activity always lands on the service order, so
 * a task instance's materials read back in the order's history with the task named.
 *
 * Once the owner is done (lockedBecause()) every write here is refused, so a request sent
 * by hand or the assistant cannot move stock on a list the screen shows read-only.
 * release() is not a write on a living list and is never refused.
 *
 * A booking by someone who drives a vehicle takes from that vehicle first and the
 * rest from the warehouse (VanStock::vehicleFor). The line keeps which vehicle and
 * how much came out of it, so lowering the quantity or removing the line puts that
 * part back in the vehicle and the rest in the warehouse.
 *
 * A line may name what on its werkbon it was used for (its context): a storing,
 * when it was booked from the storing's own screen. The werkbon still owns it;
 * every fact about the line also lands on that storing's timeline.
 */
class MateriableService
{
    public function __construct(private VanStock $van_stock) {}

    /**
     * @param  ?User  $booked_by  whose vehicle it comes out of first; none for a booking nobody took out of a vehicle, such as a converted quote
     * @param  ?Model  $context  what on the werkbon it was used for, such as a storing
     * @return int the id of the new line, which its changes and its removal name
     */
    public function attach(
        Model $owner,
        Material $material,
        array $attributes,
        ?User $booked_by = null,
        ?Model $context = null
    ): int {
        $this->refuseWhenLocked($owner);

        $quantity = (float) $attributes['quantity'];
        $unit = $material->unitOf($attributes['material_unit_id'] ?? null);
        $factor = MaterialUnit::stockFactorOf($unit);
        $vehicle = $booked_by ? $this->van_stock->vehicleFor($booked_by, $material) : null;
        $stock = $this->take($vehicle, $material, $quantity * $factor);

        $materials = $owner->materials();
        $now = $owner->freshTimestamp();
        $materiable_id = $materials->newPivotStatement()->insertGetId([
            $materials->getForeignPivotKeyName() => $owner->getKey(),
            $materials->getMorphType() => $materials->getMorphClass(),
            $materials->getRelatedPivotKeyName() => $material->getKey(),
            'material_unit_id' => $unit?->id,
            'quantity' => $quantity,
            'unit_factor' => $factor,
            'unforseen' => $attributes['unforseen'] ?? false,
            ...$this->vehiclePart($stock->van?->vehicle, $stock->fromVehicle()),
            'context_type' => $context?->getMorphClass(),
            'context_id' => $context?->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->announce($owner, fn ($order, $task) => new MaterialAttachedToOrder(
            $order,
            self::lineName($material, $unit),
            $quantity,
            $task,
            [$material, ...array_filter([$context])],
            $stock->stock_before,
            $stock->stock_after,
            $stock->van,
        ));

        return $materiable_id;
    }

    public function detach(Model $owner, string $materiable_id): void
    {
        $this->refuseWhenLocked($owner);

        $pivot_query = $owner->materials()
            ->newPivotQuery()
            ->where('materiables.id', $materiable_id);

        $record = $this->lineOf($pivot_query);
        $material = Material::find($record->material_id);
        $quantity = (float) $record->quantity;

        $pivot_query->delete();

        if (!$material) {
            return;
        }

        $stock = $this->giveBack($record, $material, $quantity * (float) $record->unit_factor);

        $this->announce($owner, fn ($order, $task) => new MaterialDetachedFromOrder(
            $order,
            self::lineName($material, $material->findUnit($record->material_unit_id)),
            $quantity,
            $task,
            [$material, ...$this->contextOf($record)],
            $stock->stock_before,
            $stock->stock_after,
            $stock->van,
        ));
    }

    /** @param  ?User  $booked_by  whose vehicle more of it comes out of, when the line has none of its own */
    public function update(Model $owner, string $materiable_id, array $attributes, ?User $booked_by = null): void
    {
        $this->refuseWhenLocked($owner);

        $pivot_query = $owner->materials()
            ->newPivotQuery()
            ->where('materiables.id', $materiable_id);

        $record = $this->lineOf($pivot_query);
        $material = Material::find($record->material_id);

        if (!$material) {
            $pivot_query->update($attributes);

            return;
        }

        $old_quantity = $record->quantity !== null ? (float) $record->quantity : null;
        $new_quantity = array_key_exists('quantity', $attributes) ? (float) $attributes['quantity'] : $old_quantity;
        $stock = new StockMovement;

        if ($old_quantity !== null && $new_quantity > $old_quantity) {
            $vehicle = $this->lineVehicle($record) ?? ($booked_by ? $this->van_stock->vehicleFor($booked_by, $material) : null);
            $stock = $this->take($vehicle, $material, ($new_quantity - $old_quantity) * (float) $record->unit_factor);
            $attributes += $this->vehiclePart($stock->van?->vehicle ?? $vehicle, (float) $record->from_vehicle + $stock->fromVehicle());
        } elseif ($old_quantity !== null && $new_quantity < $old_quantity) {
            $stock = $this->giveBack($record, $material, ($old_quantity - $new_quantity) * (float) $record->unit_factor);
            $attributes += $this->vehiclePart($stock->van?->vehicle, (float) $record->from_vehicle - $stock->fromVehicle());
        }

        $pivot_query->update($attributes);

        if ($new_quantity !== $old_quantity) {
            $this->announce($owner, fn ($order, $task) => new MaterialQuantityChanged(
                $order,
                self::lineName($material, $material->findUnit($record->material_unit_id)),
                $old_quantity,
                $new_quantity,
                $task,
                [$material, ...$this->contextOf($record)],
                $stock->stock_before,
                $stock->stock_after,
                $stock->van,
            ));
        }

        if (
            array_key_exists('unforseen', $attributes)
            && (bool) $attributes['unforseen'] !== (bool) $record->unforseen
        ) {
            $this->announce($owner, fn ($order, $task) => new MaterialUnforeseenFlagChanged(
                $order,
                $material->name,
                (bool) $attributes['unforseen'],
                $task,
                $this->contextOf($record),
            ));
        }
    }

    /** @param  ?Model  $context  what on the werkbon it was used for, such as a storing */
    public function createFreeform(Model $owner, array $attributes, ?Model $context = null): FreeformMaterial
    {
        $this->refuseWhenLocked($owner);

        $freeform = $owner->freeformMaterials()->make($attributes);
        $freeform->context()->associate($context);
        $freeform->save();

        $this->announce($owner, fn ($order, $task) => new FreeformMaterialAdded(
            $order,
            $attributes['description'],
            (float) $attributes['quantity'],
            $task,
            $this->contextOf($freeform),
        ));

        return $freeform;
    }

    public function updateFreeform(Model $owner, FreeformMaterial $freeform, array $attributes): void
    {
        $this->refuseWhenLocked($owner);

        $previous_description = (string) $freeform->description;
        $previous_quantity = (float) $freeform->quantity;
        $previous_unforeseen = (bool) $freeform->unforseen;

        $freeform->update($attributes);

        $description = (string) $freeform->description;

        if ($description !== $previous_description) {
            $this->announce($owner, fn ($order, $task) => new FreeformMaterialRenamed(
                $order,
                $previous_description,
                $description,
                $task,
            ));
        }

        if ((float) $freeform->quantity !== $previous_quantity) {
            $this->announce($owner, fn ($order, $task) => new FreeformMaterialQuantityChanged(
                $order,
                $description,
                $previous_quantity,
                (float) $freeform->quantity,
                $task,
                $this->contextOf($freeform),
            ));
        }

        if ((bool) $freeform->unforseen !== $previous_unforeseen) {
            $this->announce($owner, fn ($order, $task) => new FreeformMaterialUnforeseenFlagChanged(
                $order,
                $description,
                (bool) $freeform->unforseen,
                $task,
                $this->contextOf($freeform),
            ));
        }
    }

    public function deleteFreeform(Model $owner, FreeformMaterial $freeform): void
    {
        $this->refuseWhenLocked($owner);

        $this->announce($owner, fn ($order, $task) => new FreeformMaterialRemoved(
            $order,
            $freeform->description,
            (float) $freeform->quantity,
            $task,
            $this->contextOf($freeform),
        ));

        $freeform->delete();
    }

    /**
     * Hands the owner's materials back to stock and drops its rows from both material
     * tables. Called from the deleting hooks: nothing below a service order cascades
     * through Eloquent, so the rows would otherwise outlive every owner that could
     * account for them.
     *
     * Deleting a single task tells every line it takes with it ($announce_lines), on
     * the werkbon that stays. Deleting a werkbon does not, because its own timeline
     * goes with it and its "Verwijderd" entry on the customer is the news; each
     * material still hears of its stock coming back.
     */
    public function release(Model $owner, string $reason, bool $announce_lines = false): void
    {
        if ($announce_lines) {
            $owner->loadMissing('freeformMaterials');
        }

        foreach ($owner->materials()->withPivot('vehicle_id', 'from_vehicle')->get() as $material) {
            $quantity = (float) ($material->pivot->quantity ?? 0);
            $own_units = $quantity * (float) ($material->pivot->unit_factor ?? 1);

            if ($own_units > 0) {
                $stock = $this->giveBack($material->pivot, $material, $own_units);

                Signals::dispatch(new MaterialStockRestored($material, $own_units, $reason, $stock->stock_before, $stock->stock_after, $stock->van));
            }

            if ($announce_lines) {
                $this->announce($owner, fn ($order, $task) => new MaterialDetachedFromOrder(
                    $order,
                    self::lineName($material, $material->findUnit($material->pivot->material_unit_id)),
                    $quantity,
                    $task,
                    [$material],
                ));
            }
        }

        if ($announce_lines) {
            foreach ($owner->freeformMaterials as $freeform) {
                $this->announce($owner, fn ($order, $task) => new FreeformMaterialRemoved(
                    $order,
                    (string) $freeform->description,
                    (float) $freeform->quantity,
                    $task,
                ));
            }
        }

        DB::table('materiables')
            ->where('materiable_type', $owner->getMorphClass())
            ->where('materiable_id', $owner->getKey())
            ->delete();

        DB::table('freeform_materials')
            ->where('freeformmateriable_type', $owner->getMorphClass())
            ->where('freeformmateriable_id', $owner->getKey())
            ->delete();
    }

    /**
     * Why the materials on this owner can no longer change, or null while they can. A
     * werkbon that is closed or went to the administration is done; a cancelled task
     * is done even while its werkbon is not.
     */
    public function lockedBecause(Model $owner): ?string
    {
        $service_order = $this->serviceOrderFor($owner);

        if ($service_order?->sent_to_administration) {
            return 'Werkbon #' . $service_order->id
                . ' is naar de administratie verzonden; het materiaal erop kan niet meer worden gewijzigd.';
        }

        if ($service_order?->is_closed) {
            return 'Werkbon #' . $service_order->id
                . ' is gesloten. Heropen hem eerst als je het materiaal nog wilt wijzigen.';
        }

        if ($owner instanceof ServiceOrderTaskInstance && $owner->is_cancelled) {
            return 'Taak "' . $owner->timelineTitle() . '" is geannuleerd; het materiaal erop kan niet meer worden gewijzigd.';
        }

        return null;
    }

    public function serviceOrderFor(Model $owner): ?ServiceOrder
    {
        if ($owner instanceof ServiceOrder) {
            return $owner;
        }

        if ($owner instanceof ServiceOrderTaskInstance) {
            return $owner->serviceOrder;
        }

        return null;
    }

    /**
     * Materials booked against a task instance still belong to that task's werkbon,
     * so every fact lands on the order with the task named alongside it.
     */
    private function announce(Model $owner, callable $build): void
    {
        $service_order = $this->serviceOrderFor($owner);

        if (!$service_order) {
            return;
        }

        Signals::dispatch($build($service_order, $this->taskTitle($owner)));
    }

    /**
     * The line a change or removal names, or a refusal: a line made offline and
     * named by its temporary id, or one somebody else removed meanwhile, must not
     * be answered with a success that changed nothing.
     */
    private function lineOf(Builder $pivot_query): object
    {
        return $pivot_query->first() ?? throw new Refusal('Deze materiaalregel bestaat niet meer. Laad de pagina opnieuw.');
    }

    private function refuseWhenLocked(Model $owner): void
    {
        $locked_because = $this->lockedBecause($owner);

        if ($locked_because !== null) {
            throw new Refusal($locked_because);
        }
    }

    /** A material as a line in another unit than its own names it: "Kabel (Rol)". */
    private static function lineName(Material $material, ?MaterialUnit $unit): string
    {
        return $unit ? $material->name . ' (' . $unit->name . ')' : $material->name;
    }

    /** Takes $quantity for a line: what the vehicle holds of it first, the rest from the warehouse. */
    private function take(?Vehicle $vehicle, Material $material, float $quantity): StockMovement
    {
        $van = $vehicle ? $this->van_stock->take($vehicle, $material, $quantity) : null;
        $from_warehouse = $quantity - ($van?->quantity ?? 0.0);

        return $this->warehouse($material, -$from_warehouse, $van);
    }

    /**
     * Gives $quantity of a line back where it came from: as much as came out of
     * its vehicle to that vehicle, the rest to the warehouse. A vehicle that is
     * gone takes nothing back.
     */
    private function giveBack(object $line, Material $material, float $quantity): StockMovement
    {
        $vehicle = $this->lineVehicle($line);
        $to_vehicle = $vehicle ? min((float) $line->from_vehicle, $quantity) : 0.0;
        $van = $to_vehicle > 0 ? $this->van_stock->put($vehicle, $material, $to_vehicle) : null;

        return $this->warehouse($material, $quantity - $to_vehicle, $van);
    }

    /** The warehouse part of a movement; the warehouse is left alone when there is none. */
    private function warehouse(Material $material, float $change, ?VanStockChange $van): StockMovement
    {
        if ($change === 0.0) {
            return new StockMovement($van);
        }

        [$stock_before, $stock_after] = $material->moveStock($change);

        return new StockMovement($van, $stock_before, $stock_after);
    }

    private function lineVehicle(object $line): ?Vehicle
    {
        return $line->vehicle_id ? Vehicle::find($line->vehicle_id) : null;
    }

    /** @return array{vehicle_id: ?int, from_vehicle: float} what a line keeps of where it came from */
    private function vehiclePart(?Vehicle $vehicle, float $from_vehicle): array
    {
        return $vehicle && $from_vehicle > 0
            ? ['vehicle_id' => $vehicle->getKey(), 'from_vehicle' => $from_vehicle]
            : ['vehicle_id' => null, 'from_vehicle' => 0];
    }

    /**
     * The record a line was used for, as a list to add to what its facts also
     * surface on: empty for a line on the werkbon alone, or when that record is
     * gone.
     *
     * @return array<int, Model>
     */
    private function contextOf(object $line): array
    {
        $type = $line->context_type ?? null;

        if (!$type || !is_subclass_of($type, Model::class)) {
            return [];
        }

        return array_filter([$type::find($line->context_id)]);
    }

    private function taskTitle(Model $owner): ?string
    {
        if (!$owner instanceof ServiceOrderTaskInstance) {
            return null;
        }

        return $owner->timelineTitle();
    }
}
