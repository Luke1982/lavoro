<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\EventUserExecution;
use App\Models\User;

/**
 * The hours a monteur registered on an appointment: start, end, break, travel.
 * Read by whoever may read the appointment, as the planner shows them on it;
 * nothing about hours is decided apart from the appointment they belong to.
 */
class EventUserExecutionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', Event::class);
    }

    public function view(User $user, EventUserExecution $execution): bool
    {
        return EventUserExecution::query()->visibleTo($user)->whereKey($execution->id)->exists();
    }
}
