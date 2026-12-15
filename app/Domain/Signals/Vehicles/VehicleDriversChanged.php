<?php

namespace App\Domain\Signals\Vehicles;

use App\Domain\Signals\BaseSignal;
use App\Domain\Signals\Users\NameListChange;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;

/**
 * People were made drivers of a vehicle or taken off it. Also goes on each of
 * those people, where "Voertuig …: Jan toegevoegd" answers since when someone
 * drives it.
 */
class VehicleDriversChanged extends BaseSignal
{
    public function __construct(public Vehicle $vehicle, public NameListChange $drivers)
    {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'vehicle.drivers_changed';
    }

    public static function label(): string
    {
        return 'Bestuurders van voertuig gewijzigd';
    }

    public function subject(): Model
    {
        return $this->vehicle;
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function activityDescription(): ?string
    {
        return 'Voertuig ' . $this->vehicle->name . ': ' . $this->drivers->sentence();
    }

    public function changes(): array
    {
        return $this->drivers->deltaChanges('drivers', 'Bestuurders erbij', 'Bestuurders eraf');
    }

    /** It also lands on the people: who drives what is for whoever may read vehicles. */
    public function requiredPermission(): ?string
    {
        return 'vehicle.read';
    }

    /** @return array<int, User> */
    public function activityContext(): array
    {
        $ids = [...$this->drivers->addedIds(), ...$this->drivers->removedIds()];

        return $ids === [] ? [] : User::withTrashed()->whereKey($ids)->get()->all();
    }
}
