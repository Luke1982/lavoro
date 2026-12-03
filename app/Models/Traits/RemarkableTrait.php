<?php

namespace App\Models\Traits;

use App\Models\Remark;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * @mixin Model
 */
trait RemarkableTrait
{
    public function remarks()
    {
        return $this->morphToMany(Remark::class, 'remarkable')
            ->withPivot('internal')
            ->wherePivot('internal', false)
            ->orderBy('created_at', 'desc')
            ->withTimestamps();
    }

    public function internalRemarks()
    {
        return $this->morphToMany(Remark::class, 'remarkable')
            ->withPivot('internal')
            ->wherePivot('internal', true)
            ->orderBy('created_at', 'desc')
            ->withTimestamps();
    }

    /**
     * Both together, which is what "de opmerkingen" of a record are when
     * nobody says which: the assistant followed one of the two and missed
     * the other half.
     */
    public function allRemarks(): MorphToMany
    {
        return $this->morphToMany(Remark::class, 'remarkable')
            ->withPivot('internal')
            ->orderBy('created_at', 'desc')
            ->withTimestamps();
    }
}
