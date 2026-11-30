<?php

namespace App\Support;

use App\Models\GeneralSetting;

/**
 * How the standard view of a werkbon shows remarks and photos, for everyone:
 * each in one box with a switch between internal and external, as the mechanic
 * view does, or internal and external each in a box of their own.
 */
class RemarksAndPhotosLayout
{
    public const SETTING = 'serviceorder_tabbed_remarks_photos';

    public static function tabbed(): bool
    {
        return GeneralSetting::get(self::SETTING, '0') === '1';
    }

    public static function setTabbed(bool $tabbed): void
    {
        GeneralSetting::set(self::SETTING, $tabbed ? '1' : '0');
    }
}
