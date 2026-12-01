<?php

namespace App\Domain\ServiceOrders;

use App\Exceptions\Refusal;
use App\Models\Event;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the customer sees of a record: its photos and remarks that are not
 * internal. Once a werkbon is closed that side is fixed, as the customer signed
 * for what it showed then. Its internal side stays open, and so does every
 * other record -- except an appointment of a closed werkbon, whose photos show
 * among the werkbon's own (ServiceOrder::customerImages).
 */
final class CustomerSide
{
    public static function isOpen(Model $record): bool
    {
        return self::fixedBy($record) === null;
    }

    /**
     * Refuses adding to the customer side of a record where it is fixed.
     *
     * @param  string  $things  What is added, in the plural: "foto's".
     * @param  string  $thing  One of them: "foto".
     */
    public static function refuseUnlessOpen(Model $record, bool $internal, string $things, string $thing): void
    {
        $closed_order = $internal ? null : self::fixedBy($record);

        if ($closed_order === null) {
            return;
        }

        throw new Refusal($record instanceof Event
            ? $closed_order->historyLabel() . ' is gesloten: ' . $things . ' bij de afspraak kun je niet meer toevoegen.'
            : $closed_order->historyLabel() . ' is gesloten: ' . $things . ' voor de klant kun je niet meer toevoegen. Een interne ' . $thing . ' kan nog wel.');
    }

    /** The closed werkbon that fixes this record's customer side, if any. */
    private static function fixedBy(Model $record): ?ServiceOrder
    {
        return match (true) {
            $record instanceof ServiceOrder => $record->is_closed ? $record : null,
            $record instanceof Event => $record->serviceOrders()->with('serviceOrderStage')->get()->firstWhere('is_closed', true),
            default => null,
        };
    }
}
