<?php

namespace App\Domain\ServiceOrders;

use App\Models\GeneralSetting;

/**
 * How many photos and remarks a werkbon needs before it closes, as the
 * administrator set them. Each side is counted on its own: a photo for the
 * customer does not make up for a missing internal one. Zero is no minimum.
 *
 * Remarks can also be held to a length: then only the remarks that long count
 * towards the minimum, and any beyond it may be as short as they like.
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
        'images' => ['relation' => 'customerImages', 'one' => 'foto voor de klant', 'many' => "foto's voor de klant"],
        'internal_images' => ['relation' => 'internalImages', 'one' => 'interne foto', 'many' => "interne foto's"],
        'remarks' => ['relation' => 'remarks', 'one' => 'opmerking voor de klant', 'many' => 'opmerkingen voor de klant'],
        'internal_remarks' => ['relation' => 'internalRemarks', 'one' => 'interne opmerking', 'many' => 'interne opmerkingen'],
    ];

    /**
     * The counted minimums that are photos: someone who may close a werkbon
     * without photos is not held to these.
     *
     * @var list<string>
     */
    public const PHOTOS = ['images', 'internal_images'];

    /**
     * The counted remarks that can be held to a length, and the field that holds it.
     *
     * @var array<string, string>
     */
    public const LENGTHS = [
        'remarks' => 'remarks_length',
        'internal_remarks' => 'internal_remarks_length',
    ];

    /** @return array<string, int> */
    public static function all(): array
    {
        return collect(self::COUNTED)
            ->map(fn (array $counted, string $field) => (int) GeneralSetting::get(self::setting($field), 0))
            ->all();
    }

    /** How many characters each required remark of this kind needs: 0, or anything not a remark, is any length. */
    public static function lengthOf(string $counted): int
    {
        return isset(self::LENGTHS[$counted]) ? (int) GeneralSetting::get(self::setting(self::LENGTHS[$counted]), 0) : 0;
    }

    /**
     * The counts and the lengths together, as the settings screen edits them.
     *
     * @return array<string, int>
     */
    public static function forSettings(): array
    {
        return [
            ...self::all(),
            ...collect(self::LENGTHS)->mapWithKeys(fn (string $field, string $counted) => [$field => self::lengthOf($counted)])->all(),
        ];
    }

    /** @param  array<string, int>  $minimums */
    public static function save(array $minimums): void
    {
        foreach (array_intersect_key($minimums, self::COUNTED + array_flip(self::LENGTHS)) as $field => $minimum) {
            GeneralSetting::set(self::setting($field), $minimum);
        }
    }

    private static function setting(string $field): string
    {
        return 'serviceorder_min_' . $field;
    }
}
