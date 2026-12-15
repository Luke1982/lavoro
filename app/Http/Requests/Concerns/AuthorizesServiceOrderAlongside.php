<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ServiceOrderLocationAnswer;
use App\Models\Event;
use App\Models\ServiceOrder;
use App\Models\User;

/**
 * An afspraak can bring a new werkbon into being with it, and can move the werkbon
 * it is on to its own location. Making a werkbon and changing one are rights of
 * their own, apart from filling in the planner, so asking for either takes that
 * right too.
 */
trait AuthorizesServiceOrderAlongside
{
    protected function mayCreateServiceOrderAlongside(User $user): bool
    {
        return !$this->boolean('create_service_order') || $user->can('create', ServiceOrder::class);
    }

    /**
     * Giving the werkbon the appointment's location changes the werkbon being
     * linked; taking it off changes the werkbon the appointment is on now.
     */
    protected function mayChangeServiceOrderLocationAlongside(User $user): bool
    {
        $answer = $this->enum('service_order_location_action', ServiceOrderLocationAnswer::class);

        if (!$answer?->changesTheServiceOrder()) {
            return true;
        }

        $event = $this->route('event');
        $service_order = $answer === ServiceOrderLocationAnswer::Apply
            ? ServiceOrder::find($this->input('eventable_id'))
            : ($event instanceof Event ? $event->serviceOrders()->first() : null);

        return $service_order === null || $user->can('update', $service_order);
    }
}
