<?php

namespace App\Domain\Mail\Layout;

use App\Models\Company;
use App\Models\EmailImage;
use App\Models\GeneralSetting;
use App\Support\AddressFormatter;
use App\Support\Placeholders;
use App\Support\RichText;
use Generator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;

/**
 * The header and footer every mail to a customer is framed in, as a beheerder
 * lays them out. Each is a group, and a group lays out what is in it the way
 * flexbox does: side by side or stacked, aligned, with space between. What is
 * in it is a block (text, logo, picture, line, space) or another group. Every
 * element has its own margin and padding.
 *
 * Stored as one setting. Until anybody designs one, the frame is what the mails
 * always had: the logo on top, a copyright line below.
 */
final class EmailLayout
{
    public const SETTING = 'email_layout';

    public const SECTIONS = ['header' => 'Kop', 'footer' => 'Voet'];

    public const BLOCKS = [
        'text' => 'Tekst',
        'logo' => 'Logo',
        'image' => 'Afbeelding',
        'divider' => 'Lijn',
        'spacer' => 'Ruimte',
    ];

    public const GROUP = 'group';

    public const DIRECTIONS = ['row', 'column'];

    public const JUSTIFY = ['start', 'center', 'end', 'between'];

    public const ALIGN_ITEMS = ['start', 'center', 'end', 'stretch'];

    public const ALIGNMENTS = ['left', 'center', 'right'];

    /** How deep elements go below the header or footer itself. */
    public const MAX_DEPTH = 4;

    public const MAX_CHILDREN = 12;

    public const SIDES = ['top', 'right', 'bottom', 'left'];

    private const PLACEHOLDERS = [
        'company_name' => 'Bedrijfsnaam',
        'company_address' => 'Adres',
        'company_phone' => 'Telefoon',
        'company_email' => 'E-mailadres',
        'company_website' => 'Website',
        'company_coc_number' => 'KvK-nummer',
        'company_vat_number' => 'Btw-nummer',
        'company_iban' => 'IBAN',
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
    public static function rules(string $name): array
    {
        $rules = [$name => ['required', 'array:' . implode(',', array_keys(self::SECTIONS))]];

        foreach (array_keys(self::SECTIONS) as $section) {
            $root = $name . '.' . $section;

            $rules += [
                $root => ['required', 'array'],
                $root . '.id' => ['required', 'string', 'max:40'],
                $root . '.type' => ['required', Rule::in([self::GROUP])],
                $root . '.color' => ['required', self::colour()],
                $root . '.font_size' => ['required', 'integer', 'between:10,20'],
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
    public static function attributes(string $name): array
    {
        return self::perElement($name, self::ATTRIBUTES);
    }

    /** @return array<string, string> the messages for an empty block, which say what to do about it */
    public static function messages(string $name): array
    {
        return self::perElement($name, [
            'html.required_if' => 'Typ een tekst, of haal het blok weg.',
            'image_id.required_if' => 'Kies een afbeelding, of haal het blok weg.',
        ]);
    }

    /** @return array<string, mixed> */
    public static function current(): array
    {
        $stored = json_decode((string) GeneralSetting::get(self::SETTING), true);

        return is_array($stored) ? $stored : self::default();
    }

    /** @param  array<string, mixed>  $layout  as validated */
    public static function save(array $layout): void
    {
        $layout = self::normalize($layout);

        GeneralSetting::set(self::SETTING, json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        EmailImage::pruneExcept(self::imageIds($layout));
    }

    /**
     * What a person sent, made safe to mail: every text cleaned of anything but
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
    public static function default(): array
    {
        return [
            'header' => self::root('header', '#ffffff', '#1f2933', 14, [
                self::node('header-logo', ['type' => 'logo', 'width' => 160, 'align' => 'center']),
            ]),
            'footer' => self::root('footer', '#ffffff', '#6b7280', 12, [
                self::node('footer-text', [
                    'type' => 'text',
                    'align' => 'center',
                    'html' => '<p>© ' . Placeholders::token('current_year') . ' ' . Placeholders::token('company_name') . '</p>',
                ]),
            ]),
        ];
    }

    /** @return array<int, array{token: string, label: string}> */
    public static function placeholders(): array
    {
        return Placeholders::offered(self::PLACEHOLDERS);
    }

    /** @return array<string, ?string> */
    public static function values(?Company $company): array
    {
        return [
            'company_name' => $company?->name ?? config('app.name'),
            'company_address' => AddressFormatter::format(
                trim($company?->address_line1 . ' ' . $company?->address_line2),
                $company?->postal_code,
                $company?->city,
            ),
            'company_phone' => $company?->phone,
            'company_email' => $company?->email,
            'company_website' => $company?->website,
            'company_coc_number' => $company?->coc_number,
            'company_vat_number' => $company?->vat_number,
            'company_iban' => $company?->iban,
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
            ->map(fn (string $label, string $section) => $label . ': ' . (self::describeChildren($layout[$section] ?? []) ?: 'leeg'))
            ->join(' · ');
    }

    /**
     * The uploaded pictures the layout shows, by id.
     *
     * @param  array<string, mixed>  $layout
     * @return Collection<int, EmailImage>
     */
    public static function images(array $layout): Collection
    {
        $ids = self::imageIds($layout);

        return $ids === [] ? new Collection : EmailImage::query()->whereKey($ids)->get()->keyBy('id');
    }

    /**
     * A group's own settings: required on the header and footer themselves,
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
            $path . '.html' => ['nullable', 'required_if:' . $type . ',text', 'string', 'max:5000'],
            $path . '.width' => ['nullable', 'required_if:' . $type . ',logo,image', 'integer', 'between:24,560'],
            $path . '.image_id' => ['nullable', 'required_if:' . $type . ',image', 'integer', 'exists:email_images,id'],
            $path . '.alt' => ['nullable', 'string', 'max:200'],
            $path . '.link' => ['nullable', 'url:http,https', 'max:500'],
            $path . '.color' => ['nullable', self::colour()],
            $path . '.height' => ['nullable', 'required_if:' . $type . ',spacer', 'integer', 'between:4,120'],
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
    private static function perElement(string $name, array $entries): array
    {
        $result = [];

        foreach (array_keys(self::SECTIONS) as $section) {
            $root = $name . '.' . $section;

            foreach ([$root, ...array_keys(iterator_to_array(self::childPaths($root)))] as $path) {
                foreach ($entries as $field => $text) {
                    $result[$path . '.' . $field] = $text;
                }
            }
        }

        return $result;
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
            'text' => [...$node, 'html' => RichText::clean($node['html'] ?? null) ?? ''],
            self::GROUP => [...$node, 'children' => array_map(self::normalizeNode(...), $node['children'] ?? [])],
            default => $node,
        };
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

    /**
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private static function root(string $section, string $background, string $color, int $font_size, array $children): array
    {
        return [
            ...self::node($section, [
                'type' => self::GROUP,
                'direction' => 'column',
                'justify' => 'start',
                'align_items' => 'stretch',
                'gap' => 8,
                'background' => $background,
                'children' => $children,
            ]),
            'padding' => ['top' => 20, 'right' => 32, 'bottom' => 20, 'left' => 32],
            'color' => $color,
            'font_size' => $font_size,
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function node(string $id, array $fields): array
    {
        $none = array_fill_keys(self::SIDES, 0);

        return ['id' => $id, 'basis' => null, 'padding' => $none, 'margin' => $none, ...$fields];
    }
}
