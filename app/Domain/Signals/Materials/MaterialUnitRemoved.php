<?php

namespace App\Domain\Signals\Materials;

use App\Domain\Signals\BaseSignal;
use App\Models\Material;
use Illuminate\Database\Eloquent\Model;

/** A material can no longer be booked in one of its other units. */
class MaterialUnitRemoved extends BaseSignal
{
    public function __construct(public Material $material, public string $unit_name)
    {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'material.unit_removed';
    }

    public static function label(): string
    {
        return 'Eenheid verwijderd';
    }

    public function subject(): Model
    {
        return $this->material;
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function activityDescription(): ?string
    {
        return 'Eenheid ' . $this->unit_name . ' verwijderd bij ' . $this->material->name;
    }
}
