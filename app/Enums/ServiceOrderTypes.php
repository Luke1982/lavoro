<?php

namespace App\Enums;

enum ServiceOrderTypes: string
{
    case installation = 'installation';
    case service = 'service';
    case mixed = 'mixed';

    /** What the werkbon screen calls it. */
    public function label(): string
    {
        return match ($this) {
            self::installation => 'installatie',
            self::service => 'service',
            self::mixed => 'gemengd',
        };
    }

    /** @return array<int, array{id: string, name: string}> */
    public static function comboBoxArray(): array
    {
        return array_map(fn (self $type) => ['id' => $type->value, 'name' => ucfirst($type->label())], self::cases());
    }
}
