<?php

namespace App\Domain\Signals\Contracts;

use App\Support\Money;

/**
 * An amount on a contract, before and after, as the change row its timeline
 * reads: the value as a machine compares it, the label as a person reads it.
 */
trait ReportsContractPrices
{
    /** @return array<string, ?string> */
    protected static function priceChange(string $field, string $label, ?int $old_cents, ?int $new_cents): array
    {
        return [
            'field' => $field,
            'label' => $label,
            'old_value' => $old_cents === null ? null : Money::machine($old_cents),
            'new_value' => $new_cents === null ? null : Money::machine($new_cents),
            'old_label' => $old_cents === null ? null : Money::euros($old_cents / 100),
            'new_label' => $new_cents === null ? null : Money::euros($new_cents / 100),
        ];
    }
}
