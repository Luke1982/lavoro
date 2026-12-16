<?php

namespace App\Domain\Signals\Materials;

use App\Domain\Vehicles\VanStockChange;

/**
 * The stock a booking or a move changed, before and after, as the change rows
 * the material's timeline reads: the warehouse when it moved, and the vehicle
 * when that moved too. Every signal that moves stock reports it this way, so
 * the stock column never needs a generic entry of its own beside it.
 */
trait ReportsStock
{
    /** @return array<int, array<string, ?string>> */
    protected static function stockChanges(?float $before, ?float $after, ?VanStockChange $van = null): array
    {
        $changes = [];

        if ($before !== null || $after !== null) {
            $changes[] = self::countChange('stock', 'Voorraad', $before, $after);
        }

        if ($van !== null) {
            $changes[] = self::countChange('vehicle_stock', 'In ' . $van->vehicle->name, $van->before, $van->after);
        }

        return $changes;
    }

    /** What a werkbon line says about the vehicle it took from or gave back to. */
    protected static function vanSuffix(?VanStockChange $van, string $word): string
    {
        return $van === null ? '' : '. ' . $van->quantity . ' ' . $word . ' ' . $van->vehicle->name;
    }

    /** @return array<string, ?string> */
    private static function countChange(string $field, string $label, ?float $before, ?float $after): array
    {
        $old = $before === null ? null : (string) $before;
        $new = $after === null ? null : (string) $after;

        return [
            'field' => $field,
            'label' => $label,
            'old_value' => $old,
            'new_value' => $new,
            'old_label' => $old,
            'new_label' => $new,
        ];
    }
}
