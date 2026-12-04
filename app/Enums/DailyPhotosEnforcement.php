<?php

namespace App\Enums;

/**
 * Who a werkbon's missing photos for a planned day hold back from signing off
 * their times on that day: every monteur on it, or only its lead.
 */
enum DailyPhotosEnforcement: string
{
    case everyone = 'everyone';
    case lead = 'lead';

    public function label(): string
    {
        return match ($this) {
            self::everyone => 'Iedereen',
            self::lead => 'Alleen de hoofdverantwoordelijke',
        };
    }

    /** @return array<int, array{id: string, name: string}> */
    public static function comboBoxArray(): array
    {
        return array_map(fn (self $enforcement) => ['id' => $enforcement->value, 'name' => $enforcement->label()], self::cases());
    }
}
