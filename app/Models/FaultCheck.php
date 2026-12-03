<?php

namespace App\Models;

use App\Models\Traits\HasFaultRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A numeric keurpunt as it lies on one fault set's fault canvas: where, in
 * which group, and the fault of its own that counts while it is in none.
 */
class FaultCheck extends Model
{
    use HasFaultRules;

    protected $fillable = [
        'fault_set_id',
        'service_check_id',
        'fault_group_id',
        'combine',
        'x',
        'y',
    ];

    public function faultSet(): BelongsTo
    {
        return $this->belongsTo(FaultSet::class);
    }

    public function serviceCheck(): BelongsTo
    {
        return $this->belongsTo(ServiceCheck::class);
    }

    public function faultGroup(): BelongsTo
    {
        return $this->belongsTo(FaultGroup::class);
    }
}
