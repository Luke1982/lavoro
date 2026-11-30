<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The {{name}} tokens a person puts in a text that is filled in later: a
 * standard e-mail, or the header and footer every mail is framed in.
 */
final class Placeholders
{
    public static function token(string $name): string
    {
        return '{{' . $name . '}}';
    }

    /**
     * The tokens by name, in the order the editor offers them, with the label a
     * person picks one by.
     *
     * @param  array<string, string>  $labels
     * @return array<int, array{token: string, label: string}>
     */
    public static function offered(array $labels): array
    {
        return collect($labels)
            ->map(fn (string $label, string $name) => ['token' => self::token($name), 'label' => $label])
            ->values()
            ->all();
    }

    /**
     * The names of the tokens a template holds.
     *
     * @return array<int, string>
     */
    public static function in(string $template): array
    {
        preg_match_all('/\{\{([a-z_]+)\}\}/', $template, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * One pass over the template, so a value that happens to contain a token is
     * never filled in a second time. In HTML a value is escaped and keeps its
     * line breaks; on a single line of plain text it loses them instead.
     *
     * @param  array<string, ?string>  $values
     */
    public static function fill(string $template, array $values, bool $html): string
    {
        $replacements = collect($values)->mapWithKeys(fn (?string $value, string $name) => [
            self::token($name) => $html ? nl2br(e($value), false) : Str::squish((string) $value),
        ]);

        return strtr($template, $replacements->all());
    }
}
