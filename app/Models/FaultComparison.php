<?php

namespace App\Models;

use App\Models\Traits\HasFaultRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * How far the faults of two loose keurpunten (two FaultChecks), or of the pairs
 * of equal nominal value and unit in two groups (two FaultGroups), may lie apart.
 * Its rules are a percentage of the nominal value or an amount, like a fault.
 */
class FaultComparison extends Model
{
    use HasFaultRules;

    protected $fillable = [
        'fault_set_id',
        'first_type',
        'first_id',
        'second_type',
        'second_id',
        'combine',
    ];

    public function faultSet(): BelongsTo
    {
        return $this->belongsTo(FaultSet::class);
    }

    public function first(): MorphTo
    {
        return $this->morphTo();
    }

    public function second(): MorphTo
    {
        return $this->morphTo();
    }
}
