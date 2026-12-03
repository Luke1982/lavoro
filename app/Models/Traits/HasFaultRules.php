<?php

namespace App\Models\Traits;

use App\Enums\FaultCombine;
use App\Models\FaultRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A maximum fault made of rules: a fault group's, a loose keurpunt's own, or the
 * largest difference a comparison allows. Which rule counts when there are more
 * is the record's `combine`.
 *
 * @mixin Model
 */
trait HasFaultRules
{
    public function initializeHasFaultRules(): void
    {
        $this->mergeCasts(['combine' => FaultCombine::class]);
    }

    /** @return MorphMany<FaultRule, $this> */
    public function rules(): MorphMany
    {
        return $this->morphMany(FaultRule::class, 'ruleable')->orderBy('order');
    }
}
