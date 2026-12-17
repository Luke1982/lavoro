<?php

namespace App\Enums;

/**
 * Where the materials that come along with a product on a quote come from.
 */
enum QuoteMaterialSources: string
{
    /** A list of the product's own, apart from what it takes to install it. */
    case own = 'own';

    /** The materials needed to install it, each always taken along. */
    case installation = 'installation';

    /** The materials needed to install it, with some added, changed or left out. */
    case adjusted = 'adjusted';

    public function label(): string
    {
        return match ($this) {
            self::own => 'Eigen lijst',
            self::installation => 'Gelijk aan de montagematerialen',
            self::adjusted => 'Montagematerialen, aangepast',
        };
    }

    /** For the product's history, which stores the value. */
    public static function labelOf(?string $value): ?string
    {
        return $value === null ? null : self::tryFrom($value)?->label();
    }

    /** @return array<int, array{id: string, name: string}> */
    public static function comboBoxArray(): array
    {
        return array_map(fn (self $source) => ['id' => $source->value, 'name' => $source->label()], self::cases());
    }
}
