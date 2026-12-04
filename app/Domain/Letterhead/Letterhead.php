<?php

namespace App\Domain\Letterhead;

use App\Models\Company;
use App\Models\GeneralSetting;
use App\Models\LetterheadImage;
use App\Support\AddressFormatter;
use App\Support\Placeholders;
use App\Support\RichText;
use Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;

/**
 * The header and footer a mail or a PDF to a customer is framed in, as a
 * beheerder lays them out: the company's letterhead, one for each kind. A PDF
 * also has a closing, printed once below its content: where a keuring warns
 * that a machine taken apart or near a fire has to be inspected again.
 *
 * Each part is a group, and a group lays out what is in it the way flexbox
 * does: side by side or stacked, aligned, with space between. What is in it is
 * a block (text, logo, picture, line, space, table, warning) or another group.
 * Every element has its own margin and padding.
 *
 * Stored as one setting per kind. Until anybody designs one, the frame is what
 * the documents always had: the logo on top, below a copyright line in a mail
 * and the address and the general terms on paper.
 */
final class Letterhead
{
    public const SECTIONS = ['header' => 'Kop', 'closing' => 'Slot', 'footer' => 'Voet'];

    public const BLOCKS = [
        'text' => 'Tekst',
        'logo' => 'Logo',
        'image' => 'Afbeelding',
        'divider' => 'Lijn',
        'spacer' => 'Ruimte',
        'table' => 'Tabel',
        'notice' => 'Waarschuwing',
    ];

    public const GROUP = 'group';

    public const DIRECTIONS = ['row', 'column'];

    public const JUSTIFY = ['start', 'center', 'end', 'between'];

    public const ALIGN_ITEMS = ['start', 'center', 'end', 'stretch'];

    public const ALIGNMENTS = ['left', 'center', 'right'];

    public const VERTICAL_ALIGNMENTS = ['top', 'middle', 'bottom'];

    public const MAX_TABLE_ROWS = 20;

    public const MAX_TABLE_COLUMNS = 6;

    /** How deep elements go below the header or footer itself. */
    public const MAX_DEPTH = 4;

    public const MAX_CHILDREN = 12;

    public const SIDES = ['top', 'right', 'bottom', 'left'];

    private const COMPANY_PLACEHOLDERS = [
        'company_name' => 'Bedrijfsnaam',
        'company_address' => 'Adres',
        'company_address_line1' => 'Adresregel',
        'company_address_line2' => 'Tweede adresregel',
        'company_postal_city' => 'Postcode en plaats',
        'company_country' => 'Land',
        'company_phone' => 'Telefoon',
        'company_email' => 'E-mailadres',
        'company_website' => 'Website',
        'company_contact_lines' => 'Adres en contact onder elkaar',
        'company_coc_number' => 'KvK-nummer',
        'company_vat_number' => 'Btw-nummer',
        'company_iban' => 'IBAN',
        'company_line' => 'Bedrijfsnaam, KvK, btw en IBAN op één regel',
        'current_year' => 'Huidig jaar',
    ];

    private const ATTRIBUTES = [
        'type' => 'soort',
        'direction' => 'richting',
        'justify' => 'uitlijning',
        'align_items' => 'uitlijning',
        'html' => 'tekst',
        'width' => 'breedte',
        'basis' => 'breedte in de rij',
        'image_id' => 'afbeelding',
        'link' => 'link',
        'height' => 'hoogte',
        'background' => 'achtergrondkleur',
        'color' => 'kleur',
        'gap' => 'tussenruimte',
        'children' => 'inhoud',
        'padding.*' => 'binnenruimte',
        'margin.*' => 'marge',
    ];

    /** @return array<string, array<int, mixed>> the rules for a layout sent along under this name */
    public static function rules(string $name, LetterheadKind $kind): array
    {
        $rules = [$name => ['required', 'array:' . implode(',', array_keys($kind->sections()))]];

        foreach (array_keys($kind->sections()) as $section) {
            $root = $name . '.' . $section;

            $rules += [
                $root => ['required', 'array'],
                $root . '.id' => ['required', 'string', 'max:40'],
                $root . '.type' => ['required', Rule::in([self::GROUP])],
                $root . '.color' => ['required', self::colour()],
                $root . '.font_size' => ['required', 'numeric', 'multiple_of:0.5', 'between:8,20'],
                ...self::groupRules($root, null),
                ...self::boxRules($root),
            ];

            foreach (self::childPaths($root) as $path => $depth) {
                $rules += self::childRules($path, $depth);
            }
        }

        return $rules;
    }

    /** @return array<string, string> what each field is called in a message, at every depth */
    public static function attributes(string $name, LetterheadKind $kind): array
    {
        return self::perElement($name, $kind, self::ATTRIBUTES);
    }

    /** @return array<string, string> the messages for an empty block, which say what to do about it */
    public static function messages(string $name, LetterheadKind $kind): array
    {
        return self::perElement($name, $kind, [
            'html.required_if' => 'Typ een tekst, of haal het blok weg.',
            'image_id.required_if' => 'Kies een afbeelding, of haal het blok weg.',
        ]);
    }

    /** @return array<string, mixed> what is saved, or else the starting point to design from */
    public static function current(LetterheadKind $kind): array
    {
        return self::designed($kind) ?? self::default($kind);
    }

    /**
     * The letterhead as a beheerder saved it; null as long as nobody did, and
     * the documents keep looking as they did before. A part it was saved
     * without, because the part did not exist yet, is the part's starting
     * point: a keuring designed before it had a closing keeps its warning.
     *
     * @return array<string, mixed>|null
     */
    public static function designed(LetterheadKind $kind): ?array
    {
        $stored = json_decode((string) GeneralSetting::get($kind->setting()), true);

        if (!is_array($stored)) {
            return null;
        }

        return $stored + array_intersect_key(self::default($kind), $kind->sections());
    }

    /**
     * Stores the letterhead and lets go of the pictures no letterhead shows any
     * more, of either kind.
     *
     * @param  array<string, mixed>  $layout  as validated
     */
    public static function save(LetterheadKind $kind, array $layout): void
    {
        $layout = self::normalize($layout);

        GeneralSetting::set($kind->setting(), json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $in_use = collect(LetterheadKind::cases())->flatMap(fn (LetterheadKind $other) => self::imageIds(self::current($other)));
        LetterheadImage::pruneExcept($in_use->unique()->values()->all());
    }

    /**
     * What a person sent, made safe to send: every text cleaned of anything but
     * the editor's own markup.
     *
     * @param  array<string, mixed>  $layout  as validated
     * @return array<string, mixed>
     */
    public static function normalize(array $layout): array
    {
        return array_map(self::normalizeNode(...), $layout);
    }

    /** @return array<string, mixed> */
    public static function default(LetterheadKind $kind): array
    {
        return LetterheadDefaults::for($kind);
    }

    /**
     * The company's own details, and on a document's letterhead what that
     * document fills in about itself.
     *
     * @return array<int, array{token: string, label: string}>
     */
    public static function placeholders(LetterheadKind $kind): array
    {
        $document = $kind->document();

        return Placeholders::offered([...self::COMPANY_PLACEHOLDERS, ...($document ? $document::placeholders() : [])]);
    }

    /**
     * The company's placeholders, and those of the document the letterhead
     * frames, which win: a quote fills in the company as it was when sent.
     *
     * @param  array<string, ?string>  $document
     * @return array<string, ?string>
     */
    public static function values(?Company $company, array $document = []): array
    {
        return [...self::companyValues($company?->details() ?? []), ...$document];
    }

    /**
     * The company's placeholders from its details, as Company::details() gives
     * them or as a quote kept them.
     *
     * @param  array<string, ?string>  $details
     * @return array<string, ?string>
     */
    public static function companyValues(array $details): array
    {
        $postal_city = trim(($details['postal_code'] ?? '') . ' ' . ($details['city'] ?? '')) ?: null;

        return [
            'company_name' => $details['name'] ?? config('app.name'),
            'company_address' => AddressFormatter::format(
                trim(($details['address_line1'] ?? '') . ' ' . ($details['address_line2'] ?? '')),
                $details['postal_code'] ?? null,
                $details['city'] ?? null,
            ),
            'company_address_line1' => $details['address_line1'] ?? null,
            'company_address_line2' => $details['address_line2'] ?? null,
            'company_postal_city' => $postal_city,
            'company_country' => $details['country'] ?? null,
            'company_phone' => $details['phone'] ?? null,
            'company_email' => $details['email'] ?? null,
            'company_website' => $details['website'] ?? null,
            'company_contact_lines' => implode("\n", array_filter([
                $details['address_line1'] ?? null,
                $details['address_line2'] ?? null,
                $postal_city,
                $details['phone'] ?? null,
                $details['email'] ?? null,
                $details['website'] ?? null,
            ])) ?: null,
            'company_coc_number' => $details['coc_number'] ?? null,
            'company_vat_number' => $details['vat_number'] ?? null,
            'company_iban' => $details['iban'] ?? null,
            'company_line' => implode(' · ', array_filter([
                $details['name'] ?? null,
                ($details['coc_number'] ?? null) ? 'KvK ' . $details['coc_number'] : null,
                ($details['vat_number'] ?? null) ? 'Btw ' . $details['vat_number'] : null,
                ($details['iban'] ?? null) ? 'IBAN ' . $details['iban'] : null,
            ])) ?: null,
            'current_year' => now()->format('Y'),
        ];
    }

    /**
     * What the activity trail says of a layout: what is in the header and the
     * footer, by name, a group with its content between brackets. The layout
     * itself is a page of JSON nobody reads.
     */
    public static function describe(?string $stored): ?string
    {
        $layout = json_decode((string) $stored, true);

        if (!is_array($layout)) {
            return null;
        }

        return collect(self::SECTIONS)
            ->filter(fn (string $label, string $section) => isset($layout[$section]))
            ->map(fn (string $label, string $section) => $label . ': ' . (self::describeChildren($layout[$section]) ?: 'leeg'))
            ->join(' · ');
    }

    /**
     * The uploaded pictures the layout shows, by id.
     *
     * @param  array<string, mixed>  $layout
     * @return Collection<int, LetterheadImage>
     */
    public static function images(array $layout): Collection
    {
        $ids = self::imageIds($layout);

        return $ids === [] ? new Collection : LetterheadImage::query()->whereKey($ids)->get()->keyBy('id');
    }

    /**
     * A group's own settings: required on the header, closing and footer themselves,
     * on an element below them only when that element is a group.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function groupRules(string $path, ?string $type): array
    {
        $required = $type === null ? 'required' : 'required_if:' . $type . ',' . self::GROUP;
        $present = $type === null ? 'present' : 'present_if:' . $type . ',' . self::GROUP;

        return [
            $path . '.direction' => ['nullable', $required, Rule::in(self::DIRECTIONS)],
            $path . '.justify' => ['nullable', $required, Rule::in(self::JUSTIFY)],
            $path . '.align_items' => ['nullable', $required, Rule::in(self::ALIGN_ITEMS)],
            $path . '.gap' => ['nullable', $required, 'integer', 'between:0,48'],
            $path . '.background' => ['nullable', self::colour()],
            $path . '.children' => [$present, 'array', 'max:' . self::MAX_CHILDREN],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private static function boxRules(string $path): array
    {
        $rules = [];

        foreach (['padding', 'margin'] as $box) {
            $rules[$path . '.' . $box] = ['required', 'array:' . implode(',', self::SIDES)];

            foreach (self::SIDES as $side) {
                $rules[$path . '.' . $box . '.' . $side] = ['required', 'integer', 'between:0,80'];
            }
        }

        return $rules;
    }

    /**
     * An element below the header or footer. At the deepest level it can no
     * longer be a group.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function childRules(string $path, int $depth): array
    {
        $type = $path . '.type';
        $nests = $depth < self::MAX_DEPTH;

        return [
            $path => ['required', 'array'],
            $path . '.id' => ['required', 'string', 'max:40'],
            $type => ['required', Rule::in($nests ? [...array_keys(self::BLOCKS), self::GROUP] : array_keys(self::BLOCKS))],
            $path . '.basis' => ['nullable', 'integer', 'between:10,100'],
            $path . '.align' => ['nullable', Rule::in(self::ALIGNMENTS)],
            $path . '.valign' => ['nullable', Rule::in(self::VERTICAL_ALIGNMENTS)],
            $path . '.html' => ['nullable', 'required_if:' . $type . ',text,notice', 'string', 'max:5000'],
            $path . '.width' => ['nullable', 'required_if:' . $type . ',logo,image', 'integer', 'between:24,560'],
            $path . '.image_id' => ['nullable', 'required_if:' . $type . ',image', 'integer', 'exists:letterhead_images,id'],
            $path . '.alt' => ['nullable', 'string', 'max:200'],
            $path . '.link' => ['nullable', 'url:http,https', 'max:500'],
            $path . '.color' => ['nullable', self::colour()],
            $path . '.height' => ['nullable', 'required_if:' . $type . ',spacer', 'integer', 'between:4,120'],
            $path . '.font_size' => ['nullable', 'numeric', 'multiple_of:0.5', 'between:8,32'],
            $path . '.letter_spacing' => ['nullable', 'numeric', 'multiple_of:0.5', 'between:0,10'],
            ...self::tableRules($path, $type),
            ...self::boxRules($path),
            ...($nests ? self::groupRules($path, $type) : []),
        ];
    }

    /**
     * The same entries for every element there can be, the header and footer
     * themselves included.
     *
     * @param  array<string, string>  $entries
     * @return array<string, string>
     */
    private static function perElement(string $name, LetterheadKind $kind, array $entries): array
    {
        $result = [];

        foreach (array_keys($kind->sections()) as $section) {
            $root = $name . '.' . $section;

            foreach ([$root, ...array_keys(iterator_to_array(self::childPaths($root)))] as $path) {
                foreach ($entries as $field => $text) {
                    $result[$path . '.' . $field] = $text;
                }
            }
        }

        return $result;
    }

    /** @return array<string, array<int, mixed>> */
    private static function tableRules(string $path, string $type): array
    {
        $required = 'required_if:' . $type . ',table';

        return [
            $path . '.lines' => ['nullable', 'boolean'],
            $path . '.line_color' => ['nullable', self::colour()],
            $path . '.cell_padding' => ['nullable', $required, 'integer', 'between:0,20'],
            $path . '.widths' => ['nullable', $required, 'array', 'max:' . self::MAX_TABLE_COLUMNS],
            $path . '.widths.*' => ['integer', 'between:5,100'],
            $path . '.rows' => ['nullable', $required, 'array', 'max:' . self::MAX_TABLE_ROWS],
            $path . '.rows.*.id' => ['required', 'string', 'max:40'],
            $path . '.rows.*.background' => ['nullable', self::colour()],
            $path . '.rows.*.hide_empty' => ['nullable', 'boolean'],
            $path . '.rows.*.cells' => ['required', 'array', 'min:1', 'max:' . self::MAX_TABLE_COLUMNS],
            $path . '.rows.*.cells.*.id' => ['required', 'string', 'max:40'],
            $path . '.rows.*.cells.*.html' => ['nullable', 'string', 'max:2000'],
            $path . '.rows.*.cells.*.background' => ['nullable', self::colour()],
        ];
    }

    /**
     * Every place an element can be below a header or footer, with how deep it
     * is: its children, theirs, and so on as deep as elements may go.
     *
     * @return Generator<string, int>
     */
    private static function childPaths(string $root): Generator
    {
        $path = $root;

        for ($depth = 1; $depth <= self::MAX_DEPTH; $depth++) {
            $path .= '.children.*';

            yield $path => $depth;
        }
    }

    private static function colour(): string
    {
        return 'regex:/^#[0-9a-f]{6}$/i';
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function normalizeNode(array $node): array
    {
        return match ($node['type']) {
            'text', 'notice' => [...$node, 'html' => RichText::clean($node['html'] ?? null) ?? ''],
            'table' => self::normalizeTable($node),
            self::GROUP => [...$node, 'children' => array_map(self::normalizeNode(...), $node['children'] ?? [])],
            default => $node,
        };
    }

    /**
     * Every row as many cells as there are columns, the widths summing to the
     * full width, every cell's text cleaned like any other.
     *
     * @param  array<string, mixed>  $table
     * @return array<string, mixed>
     */
    private static function normalizeTable(array $table): array
    {
        $count = count($table['widths']);
        $total = array_sum($table['widths']) ?: 1;
        $widths = array_map(fn (int $width) => (int) round($width / $total * 100), $table['widths']);
        $widths[$count - 1] += 100 - array_sum($widths);

        $rows = array_map(fn (array $row) => [
            ...$row,
            'cells' => array_map(
                fn (int $index) => [
                    'id' => $row['cells'][$index]['id'] ?? $row['id'] . '-' . $index,
                    'background' => $row['cells'][$index]['background'] ?? null,
                    'html' => RichText::clean($row['cells'][$index]['html'] ?? null) ?? '',
                ],
                range(0, $count - 1),
            ),
        ], $table['rows']);

        return [...$table, 'widths' => $widths, 'rows' => $rows];
    }

    /** @param  array<string, mixed>  $group */
    private static function describeChildren(array $group): string
    {
        return collect($group['children'] ?? [])
            ->map(fn (array $node) => $node['type'] === self::GROUP
                ? 'groep (' . (self::describeChildren($node) ?: 'leeg') . ')'
                : mb_strtolower(self::BLOCKS[$node['type']] ?? $node['type']))
            ->join(', ');
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array<int, int>
     */
    private static function imageIds(array $layout): array
    {
        return collect(array_keys(self::SECTIONS))
            ->flatMap(fn (string $section) => iterator_to_array(self::blocksIn($layout[$section] ?? []), false))
            ->where('type', 'image')
            ->pluck('image_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $group
     * @return Generator<int, array<string, mixed>>
     */
    private static function blocksIn(array $group): Generator
    {
        foreach ($group['children'] ?? [] as $node) {
            if ($node['type'] === self::GROUP) {
                yield from self::blocksIn($node);
            } else {
                yield $node;
            }
        }
    }
}
