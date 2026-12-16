<?php

namespace App\Policies;

use App\Models\User;

/**
 * Everyone arranges their own dashboard and nobody else's: the layout is always
 * the signed-in person's, never one a request names.
 *
 * Which tiles somebody may put on it is decided here as well: a tile shows
 * records, and the right to see those records on the dashboard is what decides
 * whether the tile is offered at all.
 */
class DashboardLayoutPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function update(User $user): bool
    {
        return true;
    }

    /**
     * The kaart of keuringen and storingen draws whichever of the two this person
     * may see as a list, so it is offered as soon as either is.
     */
    public function seeWidget(User $user, string $widget): bool
    {
        if (str_starts_with($widget, 'kpi.')) {
            return $user->hasPermission('dashboard.see_stats');
        }

        return match ($widget) {
            'open_orders' => $user->hasPermission('dashboard.see_stats'),
            'planned_map' => $user->hasPermission('dashboard.see_map'),
            'agenda' => $user->hasPermission('dashboard.see_events'),
            'upcoming_inspections' => $user->hasPermission('dashboard.see_upcoming_servicejobs'),
            'open_tickets' => $user->hasPermission('dashboard.see_pending_tickets'),
            'recent_orders' => $this->seesServiceOrders($user),
            'service_map' => $this->seeWidget($user, 'upcoming_inspections') || $this->seeWidget($user, 'open_tickets'),
            default => false,
        };
    }

    /**
     * The werkbonnenlijst is shown to anyone who had a reason to see werkbonnen
     * on the dashboard, whichever of the four verzendrechten that was.
     */
    private function seesServiceOrders(User $user): bool
    {
        return $user->hasPermission('dashboard.see_open_serviceorders.all')
            || $user->hasPermission('dashboard.see_open_serviceorders.not_sent')
            || $user->hasPermission('dashboard.see_open_serviceorders.sent_administration')
            || $user->hasPermission('dashboard.see_open_serviceorders.sent_customer');
    }
}
