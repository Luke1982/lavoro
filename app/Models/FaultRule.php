<?php

namespace App\Models;

use App\Enums\FaultRuleKinds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One rule of a maximum fault: a percentage of the nominal value, or an amount. */
class FaultRule extends Model
{
    protected $fillable = [
        'kind',
        'value',
        'order',
    ];

    protected $casts = [
        'kind' => FaultRuleKinds::class,
        'value' => 'float',
    ];

    public function ruleable(): MorphTo
    {
        return $this->morphTo();
    }
}
