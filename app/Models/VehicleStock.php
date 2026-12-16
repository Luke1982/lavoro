<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Concept;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many of a material lie in a vehicle. Changed only through VanStock, which
 * raises a signal for every move: loading, unloading and booking on a werkbon.
 *
 * @property int $vehicle_id
 * @property int $material_id
 * @property string $quantity
 */
#[Concept(
    what: 'Hoeveel van een materiaal er in een voertuig ligt, naast de voorraad in het magazijn.',
    recognised_by: 'Het voertuig en het materiaal.',
)]
class VehicleStock extends Model
{
    protected $fillable = [
        'vehicle_id',
        'material_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
