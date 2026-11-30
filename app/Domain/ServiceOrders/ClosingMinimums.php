<?php

namespace App\Domain\ServiceOrders;

use App\Models\GeneralSetting;

/**
 * How many photos and remarks a werkbon needs before it closes, as the
 * administrator set them. Each side is counted on its own: a photo for the
 * customer does not make up for a missing internal one. Zero is no minimum.
 */
final class ClosingMinimums
{
    /**
     * Per minimum: the relation on the werkbon it counts, and what one and more
     * of them are called.
     *
     * @var array<string, array{relation: string, one: string, many: string}>
     */
    public const COUNTED = [
        'images' => ['relation' => 'images', 'one' => 'foto voor de klant', 'many' => "foto's voor de klant"],
        'internal_images' => ['relation' => 'internalImages', 'one' => 'interne foto', 'many' => "interne foto's"],
        'remarks' => ['relation' => 'remarks', 'one' => 'opmerking voor de klant', 'many' => 'opmerkingen voor de klant'],
        'internal_remarks' => ['relation' => 'internalRemarks', 'one' => 'interne opmerking', 'many' => 'interne opmerkingen'],
    ];

    /** @return array<string, int> */
    public static function all(): array
    {
        return collect(self::COUNTED)
            ->map(fn (array $counted, string $field) => (int) GeneralSetting::get(self::setting($field), 0))
            ->all();
    }

    /** @param  array<string, int>  $minimums */
    public static function save(array $minimums): void
    {
        foreach (array_intersect_key($minimums, self::COUNTED) as $field => $minimum) {
            GeneralSetting::set(self::setting($field), $minimum);
        }
    }

    private static function setting(string $field): string
    {
        return 'serviceorder_min_' . $field;
    }
}
