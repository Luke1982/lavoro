<?php

namespace App\Models;

use App\Models\Traits\HasFaultRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A frame on a fault set's canvas. Every keurpunt inside it has the
 * group's maximum fault and only that one; its own fault waits until it is taken
 * out again. Not a ServiceCheckGroup: those order a keuring, these set faults.
 */
class FaultGroup extends Model
{
    use HasFaultRules;

    protected $fillable = [
        'fault_set_id',
        'name',
        'combine',
        'x',
        'y',
        'width',
        'height',
        'tint',
    ];

    public function faultSet(): BelongsTo
    {
        return $this->belongsTo(FaultSet::class);
    }

    /** @return HasMany<FaultCheck, $this> */
    public function faultChecks(): HasMany
    {
        return $this->hasMany(FaultCheck::class);
    }
}
