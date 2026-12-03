<?php

namespace App\Domain\Tools\Read;

use App\Domain\Assistant\Reading\Catalogue;
use App\Domain\Assistant\Reading\Conditions;
use App\Domain\Assistant\Reading\Diagnosis;
use App\Domain\Assistant\Reading\Fields;
use App\Domain\Assistant\Reading\RecordKinds;
use App\Domain\Assistant\Reading\RecordReader;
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
                        . '"not":true}, {"has":"werkbon","where":[...]} (relatie of soort), customer.city, {"count":"tickets","where":[...],"op":">","value":3}. '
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

            return $record === null
                ? ToolResult::notFound(ucfirst($noun) . ' #' . $call->integerArgument('id'))
                : ToolResult::ok($record, ucfirst($noun) . ' #' . $call->integerArgument('id') . ' gelezen');
        }

        $where = (array) ($call->argument('where') ?? []);
        $conditions = new Conditions($class, $call->user);

        try {
            $where = $conditions->resolve($where);
            $query = $conditions->query($where);
            $content = ['soort' => $noun, 'aantal' => $conditions->count($query)];

            if ($sum = $call->stringArgument('sum')) {
                $content['totaal_' . $sum] = $conditions->sum($query, $sum);
            }

            if ($group = $call->stringArgument('group')) {
                $grouped = $conditions->group($query, $group, $sum);
                $content['groepen'] = $grouped['groups'];
                $content['aantal_groepen'] = $grouped['total'];

                if ($grouped['more']) {
                    $content['opmerking'] = 'Hier staan de ' . count($grouped['groups']) . ' grootste van ' . $grouped['total'] . ' groepen.';
                }
            } elseif ($content['aantal'] > 0 && $content['aantal'] <= self::NAMED_UP_TO) {
                $content['records'] = $this->named($class, $query, $call->user);
            }
        } catch (Refusal $refusal) {
            return ToolResult::failed($refusal->getMessage());
        }

        $content = array_filter([
            ...$content,
            'gelezen_als' => $conditions->readAs() ?: null,
            'let_op' => (new Diagnosis($class, $call->user))->of($where, $content['aantal']) ?: null,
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
     * The matching records by name, with the customer they belong to: "#383"
     * says nothing to somebody who knows the machine as the Daikin at De
     * Gooijer, and a model handed only numbers passes only numbers on. The
     * customer's id comes along: given only the name, it linked the customer
     * as /customers/ with nothing behind it.
     *
     * @param  class-string<Model>  $class
     * @return array<int, array<string, mixed>>
     */
    private function named(string $class, Builder $query, User $user): array
    {
        $fields = new Fields($class, $user);
        $key = (new $class)->getKeyName();
        $name = collect(Fields::NAME_COLUMNS)->first(fn (string $column) => isset($fields->columns()[$column]) && $fields->refusal($column) === null);

        $records = (clone $query)
            ->reorder()
            ->orderBy($query->qualifyColumn($key))
            ->limit(self::NAMED_UP_TO)
            ->get();

        $customers = isset($fields->columns()['customer_id']) && $fields->refusal('customer_id') === null
            ? (new Conditions($class, $user))->namesFor('customer_id', $records->pluck('customer_id')->filter()->unique()->values()->all())
            : [];

        return $records
            ->map(fn (Model $record) => array_filter([
                'id' => $record->getKey(),
                'naam' => $this->nameOf($record, $name),
                'klant' => $customers[$record->getAttribute('customer_id')] ?? null,
                'klant_id' => isset($customers[$record->getAttribute('customer_id')]) ? $record->getAttribute('customer_id') : null,
            ], fn ($value) => $value !== null))
            ->all();
    }

    /** How the timeline names the record, or its name column when the timeline has nothing better. */
    private function nameOf(Model $record, ?string $name): ?string
    {
        $label = method_exists($record, 'historyLabel') ? $record->historyLabel() : null;

        if (is_string($label) && trim($label) !== '') {
            return $label;
        }

        return $name === null ? null : $record->getAttribute($name);
    }
}
