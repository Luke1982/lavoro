<?php

namespace App\Domain\Tray\Kinds;

use App\Domain\Tray\Paste\EventsOntoPlanner;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Afspraken on the bakje, set aside to find them a new place: switch on the open
 * spots in the planner and drop one in. Dropped, it moves there, and so it
 * leaves the bakje: it is no longer waiting for a place.
 */
final class EventKind extends TrayKind
{
    public static function name(): string
    {
        return 'event';
    }

    public static function model(): string
    {
        return Event::class;
    }

    public static function one(): string
    {
        return 'afspraak';
    }

    public static function many(): string
    {
        return 'afspraken';
    }

    public static function places(): array
    {
        return [
            'planner' => EventsOntoPlanner::class,
        ];
    }

    public static function leavesTrayWhenPasted(): bool
    {
        return true;
    }

    public static function visibleTo(User $user): Builder
    {
        return Event::visibleTo($user)->with(['eventType', 'serviceOrders.customer', 'customers', 'executingUsers']);
    }

    /** @param  Event  $event */
    public static function title(Model $event): string
    {
        return $event->name ?: $event->eventType?->name ?: 'Afspraak #' . $event->id;
    }

    /** In quotes: a name is whatever somebody typed. */
    public static function named(Model $event): string
    {
        return '"' . self::title($event) . '"';
    }

    /**
     * When it is now, and who does it: "02-12-2026 09:00–11:00 · Bas".
     *
     * @param  Event  $event
     */
    public static function subtitle(Model $event): ?string
    {
        return collect([
            Event::window($event->start, $event->end),
            $event->executingUsers->pluck('name')->implode(', '),
        ])->filter()->implode(' · ');
    }

    /** @param  Event  $event */
    public static function customerId(Model $event): ?int
    {
        return $event->primaryCustomer()?->id;
    }

    /** How long it lasts, so the planner shows it at its own length while it is dragged. */
    public static function minutes(Event $event): int
    {
        return (int) $event->start->diffInMinutes($event->end);
    }

    /** @param  Event  $event */
    protected static function card(Model $event): array
    {
        return [
            'minutes' => self::minutes($event),
            'url' => $event->plannerLink(),
        ];
    }
}
