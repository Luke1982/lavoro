<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\Catalogue;
use App\Domain\Assistant\Reading\Columns;
use App\Domain\Assistant\Reading\Conditions;
use App\Domain\Assistant\Reading\Diagnosis;
use App\Domain\Assistant\Reading\Fields;
use App\Domain\Assistant\Reading\RecordKinds;
use App\Domain\Assistant\Reading\RecordReader;
use App\Domain\Planning\Clock;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Exceptions\Refusal;
use App\Models\AssistantFilter;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The assistant's general read: one record by id, or a count, total or grouping
 * over every visible record that meets some conditions, or a link to the
 * overview page showing exactly those records.
 *
 * Nothing about access is decided here. The kinds come from RecordKinds (the
 * policies), the rows from each model's own visibility scope, the fields from
 * the maps the timeline uses. See docs/development/assistant-read-layer.md.
 *
 * It never returns a list of rows: a question about forty werkbonnen is
 * answered with the number and a link, so the list is read where it can be
 * sorted, opened and acted on, and not retyped by a model that might drop one.
 */
class ReadRecordsTool implements Tool
{
    /**
     * A handful of matches comes back with each one's number and name, so a
     * colleague asked for by name is a number the next step can use; looking one
     * up used to end in a count and a link, and a form that wants an id stayed out
     * of reach. Not a list for the chat: past this many it is a count and a link.
     */
    private const NAMED_UP_TO = 10;

    public static function name(): string
    {
        return 'read_records';
    }

    public function description(): string
    {
        return 'Eén record op id, of het aantal (sum: totaal, group: per waarde) van alle records die aan where '
            . 'voldoen, met link: true ook een link naar het overzicht met precies die records. Voor hoeveel, '
            . 'welk totaal en welke; noem nooit veel records in de chat.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'kind' => [
                    'type' => 'string',
                    'description' => 'werkbon, storing, machine, klant, afspraak, onderhoudscontract, offerte, '
                        . 'product, materiaal, project, medewerker, ...; een onbekende geeft de lijst.',
                ],
                'id' => [
                    'type' => 'integer',
                    'description' => 'Eén record met alle velden.',
                ],
                'where' => [
                    'type' => 'array',
                    'items' => ['type' => 'object'],
                    'description' => 'Allemaal: {"field":"order_date","op":"<","value":"2026-10-25"}, {"has":"events",'
                        . '"not":true}, {"has":"werkbon","where":[...]} (relatie of soort), {"text":"lekkage"}, customer.city, {"count":"tickets","where":[...],"op":">","value":3}. '
                        . 'Een van: {"or":[...]}. not:true keert om. op: = != < > <= >= in like '
                        . 'empty filled placeholder.',
                ],
                'sum' => [
                    'type' => 'string',
                    'description' => 'Getalveld of berekend veld om op te tellen, met group per waarde.',
                ],
                'group' => [
                    'type' => 'string',
                    'description' => 'Veld, toestand, relatie of soort om per waarde te tellen: customer_id, executingUsers (per monteur), klant.',
                ],
                'sort' => [
                    'type' => 'string',
                    'description' => 'Veld om de records op te ordenen, -veld van hoog naar laag; met limit voor duurste, laatste of eerste.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'description' => 'Hoeveel records te tonen (1 tot 25).',
                ],
                'columns' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Velden per getoond record (tot 10, of met limit), ook via een relatie: '
                        . '["content", "serviceOrders.description"].',
                ],
                'members' => [
                    'type' => 'boolean',
                    'description' => 'Met group: per groep ook de namen, voor "wie heeft welke".',
                ],
                'link' => [
                    'type' => 'boolean',
                    'description' => 'Ook een link naar het overzicht.',
                ],
                'describe' => [
                    'type' => 'boolean',
                    'description' => 'Alleen alle velden, toestanden en relaties van de soort.',
                ],
            ],
            'required' => ['kind'],
            'additionalProperties' => false,
        ];
    }

    /**
     * May this person read this kind at all; which records is the scope's
     * business. An unknown kind passes, and so does a kind the assistant never
     * reads (a koppeling, an instelling), so execute can say which ones exist and
     * that this one is not among them, rather than "no rights".
     */
    public function authorize(User $user, array $arguments): bool
    {
        $class = RecordKinds::classFor(is_string($arguments['kind'] ?? null) ? $arguments['kind'] : null);

        return $class === null || !RecordKinds::isReadable($class) || RecordKinds::mayRead($class, $user);
    }

    /** Velden en voorwaarden moeten uit de vraag naar kolommen vertaald worden, maar de foutmeldingen zeggen welke er zijn. */
    public static function difficulty(): int
    {
        return 5;
    }

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public static function availableTo(): array
    {
        return ToolProfile::all();
    }

    public function execute(ToolCall $call): ToolResult
    {
        try {
            $class = RecordKinds::resolve($call->stringArgument('kind'), $call->user);
        } catch (Refusal $refusal) {
            return ToolResult::failed($refusal->getMessage());
        }

        $noun = RecordKinds::noun($class);

        if ($call->booleanArgument('describe')) {
            return ToolResult::ok(Catalogue::describeFor($class, $call->user), 'Velden van ' . RecordKinds::plural($class));
        }

        if ($call->wasGiven('id')) {
            $also = array_values(array_filter(['where', 'sum', 'group', 'link'], fn (string $key) => $call->wasGiven($key)));

            if ($also !== []) {
                return ToolResult::failed('Geef óf id (één record), óf where met sum, group of link (een telling), niet allebei: '
                    . 'id gaat niet samen met ' . implode(', ', $also) . '.');
            }

            $record = app(RecordReader::class)->read($class, (int) $call->integerArgument('id'), $call->user);

            /** Five machines read one by one, each "niet gevonden", where the monteur could not see any of them. */
            return $record === null
                ? (RecordKinds::isPartlyVisible($class, $call->user)
                    ? ToolResult::failed(ucfirst($noun) . ' #' . $call->integerArgument('id') . ' is niet gevonden of niet zichtbaar voor deze gebruiker. '
                        . 'Zeg dat in één zin en zoek hem niet langs een andere weg.')
                    : ToolResult::notFound(ucfirst($noun) . ' #' . $call->integerArgument('id')))
                : ToolResult::ok($record, ucfirst($noun) . ' #' . $call->integerArgument('id') . ' gelezen');
        }

        $where = (array) ($call->argument('where') ?? []);
        $conditions = new Conditions($class, $call->user);

        try {
            $where = $conditions->resolve($where);
            $query = $conditions->query($where);
            $columns = $call->wasGiven('columns') ? new Columns($class, $call->user, $call->argument('columns')) : null;
            $content = ['soort' => $noun, 'aantal' => $conditions->count($query)];

            if ($sum = $call->stringArgument('sum')) {
                $content['totaal_' . $sum] = $conditions->sum($query, $sum);
            }

            if ($group = $call->stringArgument('group')) {
                $grouped = $conditions->group($query, $group, $sum, (bool) $call->booleanArgument('members'));
                $content['groepen'] = $grouped['groups'];
                $content['aantal_groepen'] = $grouped['total'];

                if ($grouped['more']) {
                    $content['opmerking'] = 'Hier staan de ' . count($grouped['groups']) . ' grootste van ' . $grouped['total'] . ' groepen.';
                }

                $without = collect($grouped['groups'])->firstWhere('naam', Conditions::NO_GROUP)['aantal'] ?? 0;

                /** 35 of 36 keuringen had no merk this monteur may see, and the answer was "only Danfoss". */
                if ($without * 2 > $content['aantal']) {
                    $content['zonder_groep'] = $without . ' van de ' . $content['aantal'] . ' ' . RecordKinds::plural($class)
                        . ' vallen onder ' . Conditions::NO_GROUP . '. Zeg dat in één zin; de groepen zijn alleen het deel dat wel bekend is.';
                }
            } elseif ($sort = $call->stringArgument('sort')) {
                $content['records'] = $this->named($class, $query, $call->user, $conditions->sortColumn($sort), max(1, min(25, (int) ($call->integerArgument('limit') ?? self::NAMED_UP_TO))), str_starts_with(trim($sort), '-'), $columns);
            } elseif ($call->wasGiven('limit') || ($content['aantal'] > 0 && $content['aantal'] <= self::NAMED_UP_TO)) {
                $content['records'] = $this->named($class, $query, $call->user, up_to: max(1, min(25, (int) ($call->integerArgument('limit') ?? self::NAMED_UP_TO))), columns: $columns);
            } elseif ($columns !== null) {
                $content['opmerking'] = 'Kolommen staan bij de records die getoond worden: tot ' . self::NAMED_UP_TO
                    . ' vanzelf, met limit tot 25, met sort de eerste daarvan.';
            }
        } catch (Refusal $refusal) {
            return ToolResult::failed($refusal->getMessage());
        }

        $content = array_filter([
            ...$content,
            'gelezen_als' => $conditions->readAs() ?: null,
            'let_op' => (new Diagnosis($class, $call->user))->of($where, $content['aantal']) ?: null,
            'vorm' => $this->shapeOf($content, (bool) $call->booleanArgument('members'), $call->wasGiven('sort')),
        ], fn ($value) => $value !== null);

        if (!$call->booleanArgument('link')) {
            return ToolResult::ok($content, $content['aantal'] . ' ' . RecordKinds::plural($class) . ' geteld');
        }

        if (RecordKinds::overview($class) === null) {
            $content['opmerking'] = 'Voor ' . RecordKinds::plural($class) . ' is er geen overzicht om naar te linken; noem het aantal.';

            return ToolResult::ok($content, $content['aantal'] . ' ' . RecordKinds::plural($class) . ' geteld');
        }

        if (!RecordKinds::mayList($class, $call->user)) {
            $content['opmerking'] = 'Deze gebruiker mag het overzicht van ' . RecordKinds::plural($class)
                . ' niet openen, dus geen link; noem het aantal.';

            return ToolResult::ok($content, $content['aantal'] . ' ' . RecordKinds::plural($class) . ' geteld');
        }

        $summary = $conditions->describe($where);
        $filter = AssistantFilter::record($call->user, $class, $where, $summary);

        $content['link'] = $filter->url();
        $content['samenvatting'] = $summary;

        return ToolResult::ok($content, 'Link naar ' . $content['aantal'] . ' ' . RecordKinds::plural($class));
    }

    /**
     * The shape of the answer, said where the model reads it last. "Alleen wat
     * gevraagd is" sits fifteen thousand characters back in the prompt, and a
     * small model kept adding a breakdown, advice and a closing question after
     * a count; next to the numbers it is the most recent thing it read.
     */
    private function shapeOf(array $content, bool $members, bool $sorted): string
    {
        return match (true) {
            isset($content['groepen']) => 'Eén tabel met ' . (count($content['groepen']) > 15 ? 'de grootste 15 groepen en hoeveel er nog zijn' : 'alle ' . count($content['groepen']) . ' groepen')
                . ($members ? ' en hun namen' : '') . '; een top alleen als daar om gevraagd is, met wie gelijk staat met de laatste erbij. Dan de link als die er is, en stoppen.',
            $sorted && isset($content['records']) && count($content['records']) === 1 && $content['aantal'] > 1 => 'Dit ene record, met de waarde waarop geordend is; dan stoppen.',
            isset($content['records']) => 'Het aantal, en deze records als ernaar gevraagd is; dan stoppen.',
            default => 'Het aantal, en de link als die er is; dan stoppen.',
        };
    }

    /**
     * The matching records by name, with the customer they belong to: "#383"
     * says nothing to somebody who knows the machine as the Daikin at De
     * Gooijer, and a model handed only numbers passes only numbers on. The
     * customer's id comes along: given only the name, it linked the customer
     * as /customers/ with nothing behind it. At most $up_to of them: the whole
     * count is already in aantal, counted before any are named.
     *
     * @param  class-string<Model>  $class
     * @return array<int, array<string, mixed>>
     */
    private function named(string $class, Builder $query, User $user, ?string $sort = null, int $up_to = self::NAMED_UP_TO, bool $descending = false, ?Columns $columns = null): array
    {
        $fields = new Fields($class, $user);
        $key = (new $class)->getKeyName();

        /** Ordered by what was asked for, the records without a value last either way: the cheapest product is not the one without a price. */
        $records = (clone $query)
            ->reorder()
            ->when($sort !== null, fn (Builder $ordered) => $ordered
                ->orderByRaw($query->getQuery()->getGrammar()->wrap($query->qualifyColumn($sort)) . ' is null')
                ->orderBy($query->qualifyColumn($sort), $descending ? 'desc' : 'asc'))
            ->orderBy($query->qualifyColumn($key))
            ->limit($up_to)
            ->get();

        $ids = $records->pluck('customer_id')->filter()->unique()->values()->all();
        $customers = isset($fields->columns()['customer_id']) && $fields->refusal('customer_id') === null
            ? (new Conditions($class, $user))->namesFor('customer_id', $ids, pointed_at: true)
            : [];

        /** The klant's name comes with the record; its id, and so a link to a page that would refuse, only where it opens. */
        $openable = $customers === [] ? [] : (new Conditions($class, $user))->namesFor('customer_id', $ids);

        /**
         * What was asked of each record besides its name: given only names, the
         * model read every opmerking on its own to say what was in it.
         */
        $asked = $columns === null ? [] : $columns->asShown($columns->rowsOf($records));

        return $records
            ->map(fn (Model $record, int $index) => array_filter([
                ...($asked[$index] ?? []),
                'id' => $record->getKey(),
                'naam' => Conditions::nameOf($record),
                ...($sort === null ? [] : [$sort => $fields->type($sort) === 'moment' && $record->getRawOriginal($sort) !== null
                    ? Clock::toLocal($record->getRawOriginal($sort))->toDateTimeString()
                    : $record->getAttribute($sort)]),
                'klant' => $customers[$record->getAttribute('customer_id')] ?? null,
                'klant_id' => isset($openable[$record->getAttribute('customer_id')]) ? $record->getAttribute('customer_id') : null,
            ], fn ($value) => $value !== null))
            ->all();
    }
}
