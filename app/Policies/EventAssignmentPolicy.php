<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\User;

/**
 * A monteur planned on an appointment, with their hours. Read by whoever may
 * read the appointment, as the planner shows its crew on it.
 */
class EventAssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', Event::class);
    }

    public function view(User $user, EventAssignment $assignment): bool
    {
        return EventAssignment::query()->visibleTo($user)->whereKey($assignment->id)->exists();
    }
}
