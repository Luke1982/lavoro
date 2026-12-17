<?php

namespace App\Enums;

/**
 * Where a product stands in a product tree, for the product list's filter: in one at all,
 * at the top of one (it has parts and is no part itself), or a part of another product.
 */
enum ProductTreePlace: string
{
    case any = 'any';
    case top = 'top';
    case part = 'part';

    public function label(): string
    {
        return match ($this) {
            self::any => 'In een productboom',
            self::top => 'Bovenste producten',
            self::part => 'Onderdelen',
        };
    }

    /** @return array<int, array{id: string, name: string}> */
    public static function comboBoxArray(): array
    {
        return array_map(fn (self $place) => ['id' => $place->value, 'name' => $place->label()], self::cases());
    }
}
