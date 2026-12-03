<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A unit a numeric keurpunt reads in: bar, °C, A. One list, kept under
 * Keurpunten, so that keurpunten in the same unit share it and can be compared.
 */
class MeasurementUnit extends Model
{
    protected $fillable = [
        'symbol',
        'name',
    ];

    /** What the assistant calls the fields; a unit has no timeline of its own. */
    protected array $activity_labels = [
        'symbol' => 'Eenheid',
        'name' => 'Omschrijving',
    ];

    /** Every unit as a combobox lists it: [{ id, name: symbol }]. */
    public static function options(): Collection
    {
        return self::orderBy('symbol')->get(['id', 'symbol'])
            ->map(fn (MeasurementUnit $unit) => ['id' => $unit->id, 'name' => $unit->symbol]);
    }

    public function serviceChecks(): HasMany
    {
        return $this->hasMany(ServiceCheck::class);
    }
}
