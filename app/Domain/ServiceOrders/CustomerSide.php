<?php

namespace App\Domain\ServiceOrders;

use App\Exceptions\Refusal;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * What the customer sees of a record: its photos and remarks that are not
 * internal. Once a werkbon is closed that side is fixed, as the customer signed
 * for what it showed then. Its internal side stays open, and so does every
 * other record.
 */
final class CustomerSide
{
    public static function isOpen(Model $record): bool
    {
        return !($record instanceof ServiceOrder && $record->is_closed);
    }

    /**
     * Refuses adding to the customer side of a record where it is fixed.
     *
     * @param  string  $things  What is added, in the plural: "foto's".
     * @param  string  $thing  One of them: "foto".
     */
    public static function refuseUnlessOpen(Model $record, bool $internal, string $things, string $thing): void
    {
        if (!$internal && !self::isOpen($record)) {
            throw new Refusal($record->historyLabel() . ' is gesloten: ' . $things . ' voor de klant kun je niet meer toevoegen. Een interne ' . $thing . ' kan nog wel.');
        }
    }
}
