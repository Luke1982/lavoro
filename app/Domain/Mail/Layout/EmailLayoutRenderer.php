<?php

namespace App\Domain\Mail\Layout;

use App\Models\Company;
use App\Models\EmailImage;
use App\Support\Placeholders;
use Illuminate\Mail\Message;
use Illuminate\Support\Collection;

/**
 * The layout as a mail program draws it. The editor lays groups out with
 * flexbox, but Outlook knows nothing of flexbox and Gmail strips half of it, so
 * here every group becomes a table: a column one row per element, a row one
 * cell per element. Margin and padding become the padding of a cell around the
 * element, the way the editor draws them too.
 *
 * Pictures travel inside the mail. Nearly every mail program blocks outside
 * images until the reader allows them, and the files sit behind a login anyway.
 * A preview in the browser has no mail to put them in, so there they are linked.
 */
final class EmailLayoutRenderer
{
    private const HORIZONTAL = ['start' => 'left', 'center' => 'center', 'end' => 'right', 'stretch' => 'left'];

    private const VERTICAL = ['start' => 'top', 'center' => 'middle', 'end' => 'bottom', 'stretch' => 'top'];

    /** @var array<string, ?string> */
    private array $values;

    /** @var Collection<int, EmailImage> */
    private Collection $images;

    private ?Company $company;

    /** @var array<string, string> */
    private array $embedded = [];

    /** @param  array<string, mixed>  $layout */
    public function __construct(private array $layout, private ?Message $message = null)
    {
        $this->company = Company::main();
        $this->values = EmailLayout::values($this->company);
        $this->images = EmailLayout::images($layout);
    }

    public function header(): string
    {
        return $this->section($this->layout['header']);
    }

    public function footer(): string
    {
        return $this->section($this->layout['footer']);
    }

    /** @param  array<string, mixed>  $root */
    private function section(array $root): string
    {
        if (empty($root['children'])) {
            return '';
        }

        $text = 'font-family:Arial,Helvetica,sans-serif; line-height:1.5; color:' . e($root['color']) . ';'
            . ' font-size:' . (int) $root['font_size'] . 'px;';

        return $this->table('<tr><td style="' . $text . '">' . $this->node($root, stretch: true) . '</td></tr>');
    }

    /**
     * An element in its margin and padding. One that does not stretch is as
     * wide as its content, and the cell around it places it.
     *
     * @param  array<string, mixed>  $node
     */
    private function node(array $node, bool $stretch): string
    {
        $is_group = $node['type'] === EmailLayout::GROUP;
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

    /** @param  array<string, mixed>  $group */
    private function column(array $group): string
    {
        $align = self::HORIZONTAL[$group['align_items']];
        $stretch = $group['align_items'] === 'stretch';

        $rows = array_map(
            fn (array $node, int $index) => '<tr><td align="' . $align . '" style="padding-top:' . ($index ? (int) $group['gap'] : 0) . 'px;">'
                . $this->node($node, $stretch)
                . '</td></tr>',
            $group['children'],
            array_keys($group['children']),
        );

        return $this->table(implode('', $rows));
    }

    /**
     * Side by side, each element as wide as its share. What the shares leave
     * over goes where the group's alignment puts it: after, before, around, or
     * between the elements.
     *
     * @param  array<string, mixed>  $group
     */
    private function row(array $group): string
    {
        $widths = $this->shares($group['children']);
        $valign = self::VERTICAL[$group['align_items']];

        $cells = array_map(
            fn (array $node, int $width, int $index) => '<td width="' . $width . '%" valign="' . $valign . '"'
                . ' style="vertical-align:' . $valign . '; padding-left:' . ($index ? (int) $group['gap'] : 0) . 'px;">'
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
     * than the row are made smaller alike, rather than pushing the mail wider.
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

        $empty = fn (float $width) => '<td width="' . round($width, 2) . '%"></td>';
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
            'text' => '<div class="email-layout-text">'
                . Placeholders::fill((string) ($block['html'] ?? ''), $this->values, html: true)
                . '</div>',
            'logo' => $this->logo((int) $block['width']),
            'image' => $this->image($block),
            'divider' => '<div style="border-top:1px solid ' . e($block['color'] ?? '#e5e7eb') . '; font-size:0; line-height:0;">&nbsp;</div>',
            'spacer' => '<div style="height:' . (int) $block['height'] . 'px; line-height:' . (int) $block['height'] . 'px;'
                . ' font-size:0;">&nbsp;</div>',
            default => '',
        };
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

        $picture = $this->picture($this->source($file, route('files.emailImage', $image)), (int) $block['width'], $block['alt'] ?? null);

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
        if (!$this->message) {
            return $url;
        }

        return $this->embedded[$file] ??= $this->message->embed($file);
    }

    /**
     * One cell around some content, with space on each side and perhaps a
     * colour behind it.
     *
     * @param  array<string, int>  $space
     */
    private function cell(string $content, array $space, ?string $align, ?string $background, bool $stretch): string
    {
        $padding = implode(' ', array_map(fn (string $side) => (int) $space[$side] . 'px', EmailLayout::SIDES));
        $style = 'padding:' . $padding . ';' . ($align ? ' text-align:' . e($align) . ';' : '');

        return $this->table(
            '<tr><td' . ($align ? ' align="' . e($align) . '"' : '') . ' style="' . $style . '">' . $content . '</td></tr>',
            $background ? 'background-color:' . e($background) . ';' : '',
            $stretch,
        );
    }

    private function table(string $rows, string $style = '', bool $stretch = true): string
    {
        return '<table role="presentation"' . ($stretch ? ' width="100%"' : '') . ' cellpadding="0" cellspacing="0" border="0"'
            . ($style === '' ? '' : ' style="' . $style . '"') . '>' . $rows . '</table>';
    }
}
