<?php

namespace App\Models\Traits;

use App\Models\Project;
use App\Models\ServiceOrder;
use App\Models\Share;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A record that can be shared from where it lives to somewhere else. Its shares
 * go when it goes: the link has no foreign key to do that for it.
 *
 * @mixin Model
 */
trait Shareable
{
    public static function bootShareable(): void
    {
        static::deleted(fn (self $model) => $model->shares()->delete());
    }

    public function shares(): MorphMany
    {
        return $this->morphMany(Share::class, 'shareable');
    }

    /**
     * Adds, as an orWhere(), the ones shared from a project onto a werkbon this
     * person may open: shared onto every werkbon of the project, they are read there
     * by whoever may open one, project or not (ServiceOrder::sharedImages, sharedDocuments).
     */
    protected static function orSharedOntoVisibleWerkbonnen(EloquentBuilder $query, User $user): void
    {
        $model = new static;

        $query->orWhereExists(fn (QueryBuilder $shares) => $shares->from('shares')
            ->whereColumn('shares.shareable_id', $model->getQualifiedKeyName())
            ->where('shares.shareable_type', $model->getMorphClass())
            ->where('shares.source_type', (new Project)->getMorphClass())
            ->whereIn(
                'shares.source_id',
                ServiceOrder::visibleTo($user)->whereNotNull('service_orders.project_id')->select('service_orders.project_id')
            ));
    }

    /** Whether it is shared from this record onwards: a project photo onto the project's werkbonnen. */
    public function isSharedFrom(?Model $source): bool
    {
        return Share::canShareFrom($source) && $this->shares()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->exists();
    }
}
