<?php

namespace App\Domain\Letterhead;

use App\Support\Placeholders;

/**
 * The letterhead each kind has until a beheerder designs one: what the
 * documents looked like before they could be designed. A mail with the logo on
 * top and a copyright line below; a werkbon with its title, status and order
 * details; a keuring with its title, the table about the machine, and below
 * its content the warning to inspect again after a fire.
 *
 * The closing is made last, after the footer. A letterhead saved before there
 * was a closing gets this one added, and its header and footer carry the ids
 * they had here then: numbered in the old order, nothing collides, and the
 * editor never takes two elements for one.
 */
final class LetterheadDefaults
{
    private const TERMS = 'Op al onze offertes, opdrachten en overeenkomsten zijn onze algemene voorwaarden van toepassing.'
        . ' De algemene voorwaarden worden u op verzoek toegezonden.';

    private const LABEL_BACKGROUND = '#eef2f6';

    private int $next = 0;

    /** @return array<string, mixed> */
    public static function for(LetterheadKind $kind): array
    {
        $defaults = new self;

        return match ($kind) {
            LetterheadKind::email => $defaults->email(),
            LetterheadKind::serviceorder => $defaults->serviceOrder(),
            LetterheadKind::servicejob => $defaults->serviceJob(),
            LetterheadKind::quote => $defaults->quote(),
        };
    }

    /** @return array<string, mixed> */
    private function email(): array
    {
        return [
            'header' => $this->root('#1f2933', 14, [$this->logo(160, 'center')], padding: 20),
            'footer' => $this->root('#6b7280', 12, [
                $this->text('<p>© ' . $this->tokens('current_year', 'company_name') . '</p>', 'center'),
            ], padding: 20),
        ];
    }

    /** @return array<string, mixed> */
    private function serviceOrder(): array
    {
        $details = fn (array $rows) => $this->table([35, 65], $rows, lines: false);

        return [
            'header' => $this->root('#333333', 12, [
                [...$this->row([
                    [...$this->logo(196, 'left'), 'basis' => 35],
                    [...$this->group('column', [
                        [...$this->text('<p><strong>WERKBON</strong></p>', 'center', 20), 'letter_spacing' => 4],
                        [...$this->text('<p><strong>' . $this->tokens('service_order_id') . '</strong></p>', 'center', 20, '#777777'), 'letter_spacing' => 4],
                    ], gap: 0)],
                    [...$this->table([100], [
                        $this->tableRow(['Status: ' . $this->tokens('service_order_status')], hide_empty: true),
                        $this->tableRow(['Project: ' . $this->tokens('project')], hide_empty: true),
                        $this->tableRow(['Externe referentie: ' . $this->tokens('external_reference')], hide_empty: true),
                    ], lines: false, align: 'right'), 'basis' => 35, 'font_size' => 11],
                ]), 'align_items' => 'center'],
                ['type' => 'divider', 'color' => '#dddddd', ...$this->node()],
                $this->text('<p><strong>Ordergegevens</strong></p>', 'left', font_size: 14),
                $this->row([
                    $details([
                        $this->tableRow(['Ordernummer:', $this->tokens('service_order_id')]),
                        $this->tableRow(['Klant:', $this->tokens('customer_name')]),
                        $this->tableRow(['Contactpersoon:', $this->tokens('customer_contact')]),
                    ]),
                    $details([
                        $this->tableRow(['Adres:', $this->tokens('customer_address')]),
                        $this->tableRow(['PC / Plaats:', $this->tokens('customer_postal_city')]),
                        $this->tableRow(['Datum:', $this->tokens('planned_date')]),
                        $this->tableRow(['Starttijd:', $this->tokens('start_time')], hide_empty: true),
                        $this->tableRow(['Eindtijd:', $this->tokens('end_time')], hide_empty: true),
                        $this->tableRow(['Uitvoeringslocatie:', $this->tokens('execution_location')], hide_empty: true),
                    ]),
                ]),
            ]),
            'footer' => $this->root('#666666', 10, [
                $this->text('<p>' . $this->companyAddress() . ' | ' . self::TERMS . '</p>', 'center'),
            ]),
            'closing' => $this->root('#333333', 12, []),
        ];
    }

    /** @return array<string, mixed> */
    private function serviceJob(): array
    {
        $label = fn (string $text) => ['html' => '<p><strong>' . $text . '</strong></p>', 'background' => self::LABEL_BACKGROUND];

        return [
            'header' => $this->root('#111111', 11, [
                $this->logo(196, 'left'),
                $this->text('<p><strong>CHECKLIST PERIODIEKE INSPECTIE / KEURING ' . $this->tokens('product_type') . '</strong></p>', 'center', font_size: 16),
                $this->table([20, 30, 20, 30], [
                    $this->tableRow([$label('Naam klant / eigenaar'), $this->tokens('customer_name'), $label('Tel.nr.'), $this->tokens('customer_phone')]),
                    $this->tableRow([$label('Adres'), $this->tokens('location_address'), $label('Datum keuring'), $this->tokens('inspection_date')]),
                    $this->tableRow([$label('Naam keurmeester'), $this->tokens('inspector'), $label('Werkbon #'), $this->tokens('service_order_id')]),
                    $this->tableRow([$label('Merk'), $this->tokens('brand'), $label('Model / Serienummer'), $this->tokens('model_serial')]),
                    $this->tableRow([$label('Nieuwe verloopdatum'), $this->tokens('new_expiry_date'), $label('&nbsp;'), '']),
                ], lines: true),
            ]),
            'footer' => $this->root('#555555', 9, [
                $this->text('<p>' . $this->companyAddress() . ' | Gegenereerd op ' . $this->tokens('generated_at')
                    . ' | Asset ID ' . $this->tokens('asset_id') . ' | Keuring #' . $this->tokens('service_job_id') . '</p>', 'center'),
            ]),
            'closing' => [...$this->root('#111111', 11, [
                $this->notice('<p><strong>Indien de ' . $this->tokens('product_type_lower') . ' wordt gedemonteerd of is blootgesteld aan extreme hitte'
                    . ' als gevolg van een brand (van korte duur) in de directe omgeving van de ' . $this->tokens('product_type_lower')
                    . ', dan dient de inspectie/keuring opnieuw te worden uitgevoerd!</strong></p>'),
            ]), 'padding' => ['top' => 14, 'right' => 0, 'bottom' => 0, 'left' => 0]],
        ];
    }

    /** @return array<string, mixed> */
    private function quote(): array
    {
        return [
            'header' => $this->root('#333333', 10.5, [
                $this->row([
                    $this->logo(196, 'left'),
                    $this->text('<p><strong>' . $this->tokens('company_name') . '</strong><br>' . $this->tokens('company_contact_lines') . '</p>', 'right', 9.5, '#555555'),
                ]),
                $this->row([
                    $this->text('<p><strong>' . $this->tokens('customer_name') . '</strong><br>' . $this->tokens('customer_lines') . '</p>'),
                    [...$this->table([45, 55], [
                        $this->tableRow(['Offerte', $this->tokens('quote_number')]),
                        $this->tableRow(['Versie', $this->tokens('quote_version')]),
                        $this->tableRow(['Datum', $this->tokens('quote_date')]),
                        $this->tableRow(['Geldig tot en met', $this->tokens('quote_valid_until')], hide_empty: true),
                        $this->tableRow(['Locatie', $this->tokens('quote_location')], hide_empty: true),
                    ], lines: false), 'basis' => 38],
                ]),
            ]),
            'footer' => $this->root('#777777', 8.5, [
                $this->text('<p>' . $this->tokens('company_line') . '</p>', 'center'),
            ]),
            'closing' => $this->root('#333333', 10.5, []),
        ];
    }

    /** The company's name and address on one line, as the werkbon and keuring footers had it. */
    private function companyAddress(): string
    {
        return $this->tokens('company_name', 'company_address_line1', 'company_address_line2', 'company_postal_city', 'company_country');
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function root(string $color, float $font_size, array $children, int $padding = 0): array
    {
        return [
            ...$this->group('column', $children, gap: 8),
            'padding' => ['top' => $padding, 'right' => $padding ? 32 : 0, 'bottom' => $padding, 'left' => $padding ? 32 : 0],
            'color' => $color,
            'font_size' => $font_size,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function row(array $children): array
    {
        return $this->group('row', $children, gap: 12, align_items: 'start');
    }

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function group(string $direction, array $children, int $gap, string $align_items = 'stretch'): array
    {
        return [
            ...$this->node(),
            'type' => Letterhead::GROUP,
            'direction' => $direction,
            'justify' => 'start',
            'align_items' => $align_items,
            'gap' => $gap,
            'background' => null,
            'children' => $children,
        ];
    }

    /** @return array<string, mixed> */
    private function logo(int $width, string $align): array
    {
        return [...$this->node(), 'type' => 'logo', 'width' => $width, 'align' => $align];
    }

    /** @return array<string, mixed> */
    private function text(string $html, string $align = 'left', ?float $font_size = null, ?string $color = null): array
    {
        return [...$this->node(), 'type' => 'text', 'align' => $align, 'font_size' => $font_size, 'color' => $color, 'html' => $html];
    }

    /** @return array<string, mixed> */
    private function notice(string $html): array
    {
        return [...$this->node(), 'type' => 'notice', 'font_size' => null, 'color' => null, 'line_color' => '#b9c2cc', 'html' => $html];
    }

    /**
     * @param  array<int, int>  $widths
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function table(array $widths, array $rows, bool $lines, string $align = 'left'): array
    {
        return [
            ...$this->node(),
            'type' => 'table',
            'align' => $align,
            'lines' => $lines,
            'line_color' => '#b9c2cc',
            'cell_padding' => $lines ? 4 : 2,
            'widths' => $widths,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<int, string|array{html: string, background: string}>  $cells  text, or text with its own background
     * @return array<string, mixed>
     */
    private function tableRow(array $cells, bool $hide_empty = false): array
    {
        return [
            'id' => $this->id(),
            'background' => null,
            'hide_empty' => $hide_empty,
            'cells' => array_map(fn (string|array $cell) => [
                'id' => $this->id(),
                'html' => is_array($cell) ? $cell['html'] : ($cell === '' ? '' : '<p>' . $cell . '</p>'),
                'background' => is_array($cell) ? $cell['background'] : null,
            ], $cells),
        ];
    }

    private function tokens(string ...$names): string
    {
        return implode(' ', array_map(Placeholders::token(...), $names));
    }

    /** @return array<string, mixed> */
    private function node(): array
    {
        $none = array_fill_keys(Letterhead::SIDES, 0);

        return ['id' => $this->id(), 'basis' => null, 'padding' => $none, 'margin' => $none];
    }

    private function id(): string
    {
        return 'default-' . ++$this->next;
    }
}
