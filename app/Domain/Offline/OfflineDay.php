<?php

namespace App\Domain\Offline;

use App\Domain\Planning\Clock;
use App\Enums\EventStatusses;
use App\Models\Event;
use App\Models\ServiceOrder;
use App\Models\User;

/**
 * What a phone downloads in the morning so its mechanic can work without
 * internet: the planner, every werkbon they are planned on today, each keuring
 * and storing on it, and the answers the appointment card asks the server for.
 * The planner's list of the week is asked by the phone itself, at the address
 * the planner builds (day.js).
 *
 * Only addresses. The phone asks each one the normal way, so every page is
 * checked against the same policies as when it is opened by hand; one this
 * person may not see simply does not come along.
 */
class OfflineDay
{
    /**
     * @return array{pages: list<string>, requests: list<string>}
     */
    public static function for(User $user): array
    {
        $start = Clock::startOfLocalDay(Clock::today());
        $end = $start->addDay();

        $events = Event::query()
            ->whereHas('executingUsers', fn ($query) => $query->where('users.id', $user->id))
            ->where('status', '!=', EventStatusses::cancelled->value)
            ->where('start', '<', $end)
            ->where('end', '>', $start)
            ->with([
                'serviceOrders' => fn ($query) => $query->select('service_orders.id'),
                'serviceOrders.serviceJobs' => fn ($query) => $query->select('id', 'service_order_id'),
                'serviceOrders.tickets' => fn ($query) => $query->select('id', 'service_order_id'),
            ])
            ->orderBy('start')
            ->get(['events.id', 'events.start']);

        $orders = $events->flatMap->serviceOrders->unique('id');

        $pages = $orders->flatMap(fn (ServiceOrder $order) => [
            '/serviceorders/' . $order->id,
            ...$order->serviceJobs->map(fn ($job) => '/servicejobs/' . $job->id),
            ...$order->tickets->map(fn ($ticket) => '/tickets/' . $ticket->id),
        ]);

        $requests = [
            ...$orders->map(fn (ServiceOrder $order) => '/api/serviceorders/' . $order->id . '/event-widget'),
            ...$events->map(fn (Event $event) => '/api/events/' . $event->id . '/execution'),
        ];

        return [
            'pages' => $pages->prepend('/planner')->unique()->values()->all(),
            'requests' => array_values(array_unique($requests)),
        ];
    }

    /**
     * The name of this login's corner of the phone's storage. Not the tenant id
     * or the user id themselves -- no tenant id is ever handed to the client --
     * but derived from both, because record ids start at 1 in every customer and
     * two logins on one phone must never read each other's copies.
     */
    public static function storeKey(User $user): string
    {
        $tenant = tenancy()->initialized ? tenancy()->tenant->getTenantKey() : 'central';

        return substr(hash_hmac('sha256', 'offline-store|' . $tenant . '|' . $user->id, (string) config('app.key')), 0, 32);
    }
}
