<?php

namespace App\Models\Traits;

use App\Domain\Assistant\Reading\RecordKinds;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For a record that belongs to one appointment through event(): a monteur
 * planned on it, the hours somebody registered on it. Whoever may see the
 * appointment sees it, as the planner shows it on the appointment.
 *
 * @mixin Model
 *
 * @method static Builder visibleTo(?User $user)
 */
trait SeenThroughItsAppointment
{
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        /** Whoever the appointments' own rule keeps nothing from has nothing kept from them here either. */
        if ($user !== null && !RecordKinds::narrowsFor(Event::class, $user)) {
            return $query;
        }

        return $query->whereHas('event', fn (Builder $event) => $event->visibleTo($user));
    }
}
