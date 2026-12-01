<?php

namespace App\Enums;

use App\Models\GeneralSetting;

/**
 * How a werkbon shows its remarks and photos, for everyone and in both views:
 * internal and for the customer each in a box of their own, in one box behind
 * a switch, or the remarks as one list where each says which side it is on.
 * Photos have no list of their own like that, so in the last one they stay
 * behind a switch.
 */
enum RemarksAndPhotosLayout: string
{
    case separate = 'separate';
    case tabbed = 'tabbed';
    case unified = 'unified';

    public const SETTING = 'serviceorder_remarks_photos_layout';

    public static function current(): self
    {
        return self::tryFrom((string) GeneralSetting::get(self::SETTING)) ?? self::separate;
    }

    public function save(): void
    {
        GeneralSetting::set(self::SETTING, $this->value);
    }

    public function label(): string
    {
        return match ($this) {
            self::separate => 'Losse blokken',
            self::tabbed => 'Tabbladen',
            self::unified => 'Eén lijst',
        };
    }

    /** @return array<int, array{id: string, name: string}> */
    public static function comboBoxArray(): array
    {
        return array_map(fn (self $layout) => ['id' => $layout->value, 'name' => $layout->label()], self::cases());
    }
}
