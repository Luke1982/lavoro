<?php

namespace App\Domain\Signals\Materials;

class MaterialUnloadedFromVehicle extends VehicleStockMoved
{
    public static function key(): string
    {
        return 'material.unloaded_from_vehicle';
    }

    public static function label(): string
    {
        return 'Materiaal uitgeladen';
    }

    public function activityDescription(): ?string
    {
        return 'Uitgeladen uit ' . $this->van->vehicle->name . ': ' . $this->van->quantity . ' × ' . $this->material->name;
    }
}
