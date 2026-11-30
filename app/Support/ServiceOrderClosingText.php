<?php

namespace App\Support;

use App\Models\GeneralSetting;

/**
 * The text at the bottom of every werkbon PDF, just above the footer. Written in
 * the editor and kept as cleaned HTML; a text saved before there was an editor
 * is plain, and is read as one paragraph with its line breaks.
 */
class ServiceOrderClosingText
{
    public const SETTING = 'serviceorder_closing_text';

    public static function html(): ?string
    {
        $value = trim((string) GeneralSetting::get(self::SETTING, ''));
        $plain = $value === strip_tags($value);

        return RichText::clean($plain ? '<p>' . nl2br(e($value)) . '</p>' : $value);
    }

    public static function save(?string $html): void
    {
        GeneralSetting::set(self::SETTING, RichText::clean($html) ?? '');
    }
}
