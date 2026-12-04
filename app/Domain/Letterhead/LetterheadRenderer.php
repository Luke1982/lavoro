<?php

namespace App\Domain\Letterhead;

use App\Models\Company;
use App\Models\LetterheadImage;
use App\Support\Placeholders;
use Closure;
use Illuminate\Mail\Message;
use Illuminate\Support\Collection;

/**
 * The letterhead as a mail program or dompdf draws it. The editor lays groups out with
 * flexbox, but Outlook knows nothing of flexbox and Gmail strips half of it, so
 * here every group becomes a table: a column one row per element, a row one
 * cell per element. Margin and padding become the padding of a cell around the
 * element, the way the editor draws them too.
 *
 * The same tables serve a PDF: dompdf knows no flexbox either.
 *
 * Only where the pictures come from differs. In a mail they travel inside it:
 * nearly every mail program blocks outside images until the reader allows
 * them, and the files sit behind a login anyway. A preview in the browser has
 * no mail to put them in, so there they are linked. A PDF carries them inline.
 */
final class LetterheadRenderer
{
    private const HORIZONTAL = ['start' => 'left', 'center' => 'center', 'end' => 'right', 'stretch' => 'left'];

    private const VERTICAL = ['start' => 'top', 'center' => 'middle', 'end' => 'bottom', 'stretch' => 'top'];

    /**
     * On every cell, so the stylesheet of the document the letterhead frames
     * (a keuring gives every cell a border and its own font size) cannot reach
     * into it: an inline style beats a stylesheet.
     */
    private const CELL = 'border:0; font-size:inherit; line-height:inherit;';

    /** @var array<string, ?string> */
    private array $values;

    /** @var Collection<int, LetterheadImage> */
    private Collection $images;

    private ?Company $company;

    /** @var array<string, string> by file */
    private array $sources = [];

    /**
     * @param  array<string, mixed>  $layout
     * @param  Closure(string $file, string $url): string  $source  where a picture is taken from
     * @param  array<string, ?string>  $document  what the document the letterhead frames fills in about itself
     * @param  string  $typeface  the font and line height of the text, as CSS; a PDF takes the document's own
     */
    private function __construct(private array $layout, private Closure $source, array $document = [], private string $typeface = '')
    {
        $this->company = Company::main();
        $this->values = Letterhead::values($this->company, $document);
        $this->images = Letterhead::images($layout);
    }

    /**
     * @param  array<string, mixed>  $layout
     * @param  ?Message  $message  the mail being sent; none for a preview
     */
    public static function forMail(array $layout, ?Message $message): self
    {
        return new self(
            $layout,
            fn (string $file, string $url) => $message ? $message->embed($file) : $url,
            typeface: 'font-family:Arial,Helvetica,sans-serif; line-height:1.5;',
        );
    }

    /**
     * @param  array<string, mixed>  $layout
     * @param  array<string, ?string>  $document
     */
    public static function forPdf(array $layout, array $document): self
    {
        return new self(
            $layout,
            fn (string $file) => 'data:' . mime_content_type($file) . ';base64,' . base64_encode((string) file_get_contents($file)),
            $document,
        );
    }

    public function header(): string
    {
        return $this->section($this->layout['header']);
    }

    public function footer(): string
    {
        return $this->section($this->layout['footer']);
    }

    /** Below a PDF's content, once; a mail has none. */
    public function closing(): string
    {
        return isset($this->layout['closing']) ? $this->section($this->layout['closing']) : '';
    }

    /** @param  array<string, mixed>  $root */
    private function section(array $root): string
    {
        if (empty($root['children'])) {
            return '';
        }

        $text = $this->typeface . ' color:' . e($root['color']) . '; font-size:' . (float) $root['font_size'] . 'px;';

        return $this->table('<tr><td style="' . self::CELL . ' ' . $text . '">' . $this->node($root, stretch: true) . '</td></tr>');
    }

    /**
     * An element in its margin and padding. One that does not stretch is as
     * wide as its content, and the cell around it places it.
     *
     * @param  array<string, mixed>  $node
     */
    private function node(array $node, bool $stretch): string
    {
        $is_group = $this->isGroup($node);
        $content = $is_group ? $this->group($node) : $this->block($node);
        $align = $is_group ? null : ($node['align'] ?? 'left');

        $box = $this->cell($content, $node['padding'], $align, $node['background'] ?? null, $stretch);

        return array_sum($node['margin']) === 0 ? $box : $this->cell($box, $node['margin'], null, null, $stretch);
    }

    /** @param  array<string, mixed>  $group */
    private function group(array $group): string
    {
        if (empty($group['children'])) {
            return '';
        }

        return $group['direction'] === 'row' ? $this->row($group) : $this->column($group);
    }

    /**
     * Stacked, each element where the group places it, unless it is a block
     * aligned on its own.
     *
     * @param  array<string, mixed>  $group
     */
    private function column(array $group): string
    {
        $stretch = $group['align_items'] === 'stretch';
        $align = fn (array $node) => $this->isGroup($node) ? self::HORIZONTAL[$group['align_items']] : ($node['align'] ?? 'left');

        $rows = array_map(
            fn (array $node, int $index) => '<tr><td align="' . e($align($node)) . '" style="' . self::CELL . ' padding:' . ($index ? (int) $group['gap'] : 0) . 'px 0 0 0;">'
                . $this->node($node, $stretch)
                . '</td></tr>',
            $group['children'],
            array_keys($group['children']),
        );

        return $this->table(implode('', $rows));
    }

    /**
     * Side by side, each element as wide as its share and as high as its own
     * vertical alignment says, or the row's. What the shares leave over goes
     * where the row's alignment puts it: after, before, around, or between.
     *
     * @param  array<string, mixed>  $group
     */
    private function row(array $group): string
    {
        $widths = $this->shares($group['children']);
        $valign = fn (array $node) => e($node['valign'] ?? self::VERTICAL[$group['align_items']]);

        $cells = array_map(
            fn (array $node, int $width, int $index) => '<td width="' . $width . '%" valign="' . $valign($node) . '"'
                . ' style="' . self::CELL . ' vertical-align:' . $valign($node) . '; padding:0 0 0 ' . ($index ? (int) $group['gap'] : 0) . 'px;">'
                . $this->node($node, stretch: true)
                . '</td>',
            $group['children'],
            $widths,
            array_keys($group['children']),
        );

        return $this->table('<tr>' . implode('', $this->spread($cells, 100 - array_sum($widths), $group['justify'])) . '</tr>');
    }

    /**
     * Each element's share of the row: its own when it has one, an equal part
     * of what is left when it has none. Shares typed in that add up to more
     * than the row are made smaller alike, rather than pushing the page wider.
     *
     * @param  array<int, array<string, mixed>>  $children
     * @return array<int, int>
     */
    private function shares(array $children): array
    {
        $fixed = array_sum(array_map(fn (array $node) => (int) ($node['basis'] ?? 0), $children));
        $free = count(array_filter($children, fn (array $node) => empty($node['basis'])));
        $each = $free ? intdiv(max(0, 100 - $fixed), $free) : 0;
        $scale = $fixed > 100 ? 100 / $fixed : 1;

        return array_map(fn (array $node) => empty($node['basis']) ? $each : (int) floor($node['basis'] * $scale), $children);
    }

    /**
     * @param  array<int, string>  $cells
     * @return array<int, string>
     */
    private function spread(array $cells, int $leftover, string $justify): array
    {
        if ($leftover <= 0) {
            return $cells;
        }

        $empty = fn (float $width) => '<td width="' . round($width, 2) . '%" style="' . self::CELL . ' padding:0;"></td>';
        $between = count($cells) > 1 ? $leftover / (count($cells) - 1) : 0;

        return match ($justify) {
            'end' => [$empty($leftover), ...$cells],
            'center' => [$empty($leftover / 2), ...$cells, $empty($leftover / 2)],
            'between' => $between
                ? array_merge(...array_map(fn (string $cell, int $index) => $index ? [$empty($between), $cell] : [$cell], $cells, array_keys($cells)))
                : [...$cells, $empty($leftover)],
            default => [...$cells, $empty($leftover)],
        };
    }

    /** @param  array<string, mixed>  $block */
    private function block(array $block): string
    {
        return match ($block['type']) {
            'text' => '<div class="letterhead-text" style="' . $this->lettering($block) . ' line-height:inherit;">' . $this->fill($block['html'] ?? '') . '</div>',
            'table' => $this->grid($block),
            'notice' => $this->notice($block),
            'logo' => $this->logo((int) $block['width']),
            'image' => $this->image($block),
            'divider' => '<div style="border-top:1px solid ' . e($block['color'] ?? '#e5e7eb') . '; font-size:0; line-height:0;">&nbsp;</div>',
            'spacer' => '<div style="height:' . (int) $block['height'] . 'px; line-height:' . (int) $block['height'] . 'px;'
                . ' font-size:0;">&nbsp;</div>',
            default => '',
        };
    }

    /**
     * A table of text, the columns at their widths, a colour behind a row or a
     * cell, and lines between the cells or none. A row asked to hide when
     * empty is left out when every placeholder in it is: a start time nobody
     * filled in takes no line.
     *
     * @param  array<string, mixed>  $table
     */
    private function grid(array $table): string
    {
        $border = $table['lines'] ?? false ? 'border:1px solid ' . e($table['line_color'] ?? '#b9c2cc') . ';' : 'border:0;';
        $padding = (int) ($table['cell_padding'] ?? 0) . 'px';

        $rows = collect($table['rows'])
            ->reject(fn (array $row) => ($row['hide_empty'] ?? false) && $this->isEmpty($row))
            ->map(fn (array $row) => '<tr' . ($row['background'] ?? null ? ' style="background-color:' . e($row['background']) . ';"' : '') . '>'
                . implode('', array_map(
                    fn (array $cell, int $width) => '<td width="' . $width . '%" valign="top" style="font-size:inherit; line-height:inherit; vertical-align:top;'
                        . ' padding:' . $padding . '; ' . $border
                        . ($cell['background'] ?? null ? ' background-color:' . e($cell['background']) . ';' : '') . '">'
                        . '<div class="letterhead-text">' . $this->fill($cell['html'] ?? '') . '</div></td>',
                    $row['cells'],
                    $table['widths'],
                ))
                . '</tr>')
            ->implode('');

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"'
            . ' style="width:100%; border-collapse:collapse; border:0; ' . $this->lettering($table) . '">' . $rows . '</table>';
    }

    /**
     * A warning sign beside a text, both framed: the sign in a font that has
     * it, since the document's own may not.
     *
     * @param  array<string, mixed>  $notice
     */
    private function notice(array $notice): string
    {
        $line = 'border:1px solid ' . e($notice['line_color'] ?? '#b9c2cc') . ';';

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"'
            . ' style="width:100%; border-collapse:collapse; border:0; ' . $this->lettering($notice) . '"><tr>'
            . '<td width="12%" align="center" valign="middle" style="' . $line . ' padding:6px; vertical-align:middle; text-align:center;'
            . ' font-family:DejaVu Sans, sans-serif; font-size:30px; line-height:1;">&#9888;</td>'
            . '<td valign="middle" style="' . $line . ' padding:4px 6px; vertical-align:middle; font-size:inherit; line-height:inherit;">'
            . '<div class="letterhead-text">' . $this->fill($notice['html'] ?? '') . '</div></td>'
            . '</tr></table>';
    }

    /**
     * A text's or a table's own size, colour and spacing between the letters;
     * what it leaves out it takes from around it.
     *
     * @param  array<string, mixed>  $block
     */
    private function lettering(array $block): string
    {
        return 'font-size:' . (empty($block['font_size']) ? 'inherit' : (float) $block['font_size'] . 'px') . ';'
            . (empty($block['color']) ? '' : ' color:' . e($block['color']) . ';')
            . (empty($block['letter_spacing']) ? '' : ' letter-spacing:' . (float) $block['letter_spacing'] . 'px;');
    }

    /** @param  array<string, mixed>  $row */
    private function isEmpty(array $row): bool
    {
        $names = collect($row['cells'])->flatMap(fn (array $cell) => Placeholders::in($cell['html'] ?? ''));

        return $names->isNotEmpty() && $names->every(fn (string $name) => blank($this->values[$name] ?? null));
    }

    private function fill(string $html): string
    {
        return Placeholders::fill($html, $this->values, html: true);
    }

    /** Without a logo the company's name stands in its place, as it always did. */
    private function logo(int $width): string
    {
        $file = $this->company?->logoFile();

        if (!$file) {
            return '<span style="font-size:20px; font-weight:bold;">' . e($this->values['company_name']) . '</span>';
        }

        return $this->picture($this->source($file, route('files.companyLogo', $this->company)), $width, $this->values['company_name']);
    }

    /** @param  array<string, mixed>  $block */
    private function image(array $block): string
    {
        $image = $this->images->get((int) $block['image_id']);
        $file = $image?->file();

        if (!$file) {
            return '';
        }

        $picture = $this->picture($this->source($file, route('files.letterheadImage', $image)), (int) $block['width'], $block['alt'] ?? null);

        return empty($block['link'])
            ? $picture
            : '<a href="' . e($block['link']) . '" target="_blank" style="text-decoration:none;">' . $picture . '</a>';
    }

    private function picture(string $source, int $width, ?string $alt): string
    {
        return '<img src="' . e($source) . '" width="' . $width . '" alt="' . e($alt) . '"'
            . ' style="display:inline-block; width:' . $width . 'px; max-width:100%; height:auto; border:0;">';
    }

    /** Once per file: the same picture in the header and the footer is still one attachment. */
    private function source(string $file, string $url): string
    {
        return $this->sources[$file] ??= ($this->source)($file, $url);
    }

    /**
     * One cell around some content, with space on each side and perhaps a
     * colour behind it.
     *
     * @param  array<string, int>  $space
     */
    private function cell(string $content, array $space, ?string $align, ?string $background, bool $stretch): string
    {
        $padding = implode(' ', array_map(fn (string $side) => (int) $space[$side] . 'px', Letterhead::SIDES));
        $style = self::CELL . ' padding:' . $padding . ';' . ($align ? ' text-align:' . e($align) . ';' : '');

        return $this->table(
            '<tr><td' . ($align ? ' align="' . e($align) . '"' : '') . ' style="' . $style . '">' . $content . '</td></tr>',
            $background ? 'background-color:' . e($background) . ';' : '',
            $stretch,
        );
    }

    /** @param  array<string, mixed>  $node */
    private function isGroup(array $node): bool
    {
        return $node['type'] === Letterhead::GROUP;
    }

    private function table(string $rows, string $style = '', bool $stretch = true): string
    {
        $style = 'border:0; border-collapse:collapse; width:' . ($stretch ? '100%' : 'auto') . '; ' . $style;

        return '<table role="presentation"' . ($stretch ? ' width="100%"' : '') . ' cellpadding="0" cellspacing="0" border="0"'
            . ' style="' . trim($style) . '">' . $rows . '</table>';
    }
}
