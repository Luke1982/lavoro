<?php

namespace App\Domain\Signals\Materials;

class MaterialLoadedIntoVehicle extends VehicleStockMoved
{
    public static function key(): string
    {
        return 'material.loaded_into_vehicle';
    }

    public static function label(): string
    {
        return 'Materiaal ingeladen';
    }

    public function activityDescription(): ?string
    {
        return 'Ingeladen in ' . $this->van->vehicle->name . ': ' . $this->van->quantity . ' × ' . $this->material->name;
    }
}
