<?php

namespace App\Enums\Traits;

trait EnumComboBoxArrayTrait
{
    /**
     * Returns an array designed to be used with the
     * Vue ComboBox component.
     *
     * @return array<string, string>
     */
    public static function comboBoxArray(): array
    {
        return array_map(
            fn ($case) => ['id' => $case->name, 'name' => $case->value],
            self::cases()
        );
    }

    /** The case a ComboBox id names: comboBoxArray() uses the case name as id. */
    public static function tryFromName(?string $name): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        return null;
    }

    public static function validationString(): string
    {
        return implode(',', array_map(fn ($s) => $s->value, self::cases()));
    }
}
