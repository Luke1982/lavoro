<?php

namespace App\Domain\Assistant\Reading;

use App\Domain\Planning\Clock;
use App\Domain\Search\SearchTerm;
use App\Domain\Tools\ToolCall;
use App\Exceptions\Refusal;
use App\Models\User;
use App\Support\Placeholder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Turns the assistant's conditions into a query, and answers it in the database.
 *
 * The shape is fixed and never names a method:
 *
 *   [{"field": "order_date", "op": "<", "value": "2026-10-25"},
 *    {"has": "events", "not": true},
 *    {"field": "customer.city", "op": "=", "value": "Tiel"},
 *    {"or": [{"field": "serial_number", "op": "empty"}, {"field": "serial_number", "op": "like", "value": "onbekend"}]},
 *    {"field": "serial_number", "op": "like", "value": "volgt", "not": true}]
 *
 * Every condition in the list holds; one under "or" is enough. "not" turns a
 * field or an "or" around, and it turns it around exactly: no comparison ever
 * comes out unknown (a NULL), so a condition and the same condition with "not"
 * together hold every record once. Two worksheets "in orde" and "onbekend" built
 * that way never lose a machine between them.
 *
 * Every field is checked against the table and against what this person may
 * read (Fields), every relation against the model's real relation methods and
 * the related kind's own visibility. The count, the sum and the grouping run on
 * the kind's visible records (RecordKinds::query); an overview page applies the
 * same conditions on top of its own query, which follows the same policy and
 * scope. With ?filter= that page drops the defaults that would narrow it (a list
 * that opens on the running projects shows every status), so it opens on the
 * records that were counted; whatever somebody narrows further by hand, the bar
 * above the list says so.
 *
 * A refusal is a Refusal with a Dutch sentence the model can act on: which field
 * does not exist and which ones do, which operator, which date format.
 */
final class Conditions
{
    public const OPS = ['=', '!=', '<', '>', '<=', '>=', 'in', 'like', 'empty', 'filled', 'placeholder'];

    private const MAX_CONDITIONS = 10;

    private const MAX_IN = 200;

    private const MAX_GROUPS = 50;

    /** The group of the records that reach nothing this person may see. */
    public const NO_GROUP = '(geen, of niet zichtbaar)';

    /** Between the roads of a group path that goes along several at once. */
    private const ROAD_SEPARATOR = '|';

    private const MAX_MEMBERS = 10;

    private const MAX_ALL_MEMBERS = 60;

    private const COUNT_OPS = ['=', '!=', '<', '>', '<=', '>='];

    /** How many records a measure is worked out for at most, to filter or add up. */
    private const MAX_MEASURED = 2000;

    /** How many relations deep "has" and "count" may reach: machine, werkbon, afspraak, uren. */
    private const MAX_DEPTH = 4;

    /** The ways a yes or a no may be written, for a ja/nee field and for "not". */
    private const YES = [true, 1, '1', 'true', 'ja'];

    private const NO = [false, 0, '0', 'false', 'nee'];

    private Fields $fields;

    /** @var array<int, string> */
    private array $read_as = [];

    /** @param  class-string<Model>  $class */
    public function __construct(public readonly string $class, private readonly User $user, private readonly int $depth = 0)
    {
        $this->fields = new Fields($class, $user);
    }

    /** The visible records of this kind that meet every condition. */
    public function query(array $conditions): Builder
    {
        return $this->apply(RecordKinds::query($this->class, $this->user), $conditions);
    }

    /**
     * Narrows a query somebody else built: an overview page's, after its own rules.
     *
     * @param  array<int, mixed>  $conditions
     */
    public function apply(Builder $query, array $conditions): Builder
    {
        self::checkList($conditions);

        /**
         * A measure is worked out per record by the application's own code, so it
         * narrows last: over what every other condition already left.
         */
        $measured = [];

        foreach ($conditions as $condition) {
            if ($this->isMeasured($condition)) {
                $measured[] = $condition;

                continue;
            }

            $this->applyOne($query, $condition);
        }

        foreach ($measured as $condition) {
            $this->applyMeasure($query, $condition);
        }

        return $query;
    }

    /**
     * The conditions as they are meant, before they are applied: what the model
     * wrote, with the words it guessed replaced by what the records hold. Applied
     * as written, a guess counts nothing and reads as "there are none".
     *
     * - a value given for a short text field that no visible record has, but
     *   one record's value contains or sounds like it ("Mitsubishi" where the
     *   brand is "Mitsubishi Electric", "Daiken"), is read as that value; several
     *   such values are a Refusal that names them;
     * - a "has" or "count" that names a kind instead of a relation ("werkbon"
     *   for a machine) follows the shortest roads to that kind (Paths), every one
     *   of them, as "has" one of them;
     * - a field two relations away is the "has" it means (throughHas).
     *
     * What was read differently is in readAs(), for the answer to say; the
     * result is what is stored for an overview page, so the page shows what was
     * counted.
     *
     * @param  array<int, mixed>  $conditions
     * @return array<int, mixed>
     */
    public function resolve(array $conditions): array
    {
        self::checkList($conditions);

        return array_map(fn ($condition) => $this->resolveOne($condition), $conditions);
    }

    /**
     * What resolve() read differently from how it was written, in words.
     *
     * @return array<int, string>
     */
    public function readAs(): array
    {
        return array_values(array_unique($this->read_as));
    }

    private function resolveOne(mixed $condition): mixed
    {
        if (!is_array($condition) || array_is_list($condition)) {
            return $condition;
        }

        /** " not" and "Field" are typing, not a question: a refusal for them cost a round. */
        $condition = array_combine(
            array_map(fn ($key) => is_string($key) ? strtolower(trim($key)) : $key, array_keys($condition)),
            $condition,
        );

        if (is_array($condition['or'] ?? null) && array_is_list($condition['or'])) {
            $condition['or'] = array_map(
                fn ($entry) => is_array($entry) && array_is_list($entry)
                    ? array_map(fn ($part) => $this->resolveOne($part), $entry)
                    : $this->resolveOne($entry),
                $condition['or'],
            );

            return $condition;
        }

        $condition = self::throughHas($condition);

        if (is_string($condition['field'] ?? null)) {
            $condition['field'] = $this->fieldFor($condition['field']);
        }

        foreach (['has', 'count'] as $key) {
            if (is_string($condition[$key] ?? null)) {
                return $this->resolveRelated($condition, $key);
            }
        }

        return $this->resolveValues($condition);
    }

    /**
     * The column records are ordered by: a field of the kind itself that this
     * person may read, named by column or label, "-" in front for high to low.
     */
    public function sortColumn(string $sort): string
    {
        $column = $this->fields->columnFor(ltrim(trim($sort), '-'));

        if (!isset($this->fields->columns()[$column]) || $this->fields->refusal($column) !== null) {
            throw new Refusal('Ordenen kan op een veld van de ' . RecordKinds::noun($this->class) . ' zelf: ' . implode(', ', array_filter($this->fields->readable(), fn (string $field) => isset($this->fields->columns()[$field]))) . '.');
        }

        return $column;
    }

    /** A field by its label, also behind one relation: "customer.Plaats" is customer.city. */
    private function fieldFor(string $field): string
    {
        if (!str_contains($field, '.')) {
            return $this->fields->columnFor($field);
        }

        [$relation_name, $rest] = explode('.', $field, 2);
        $relation = Fields::relationOf($this->class, $relation_name);

        if ($relation === null || str_contains($rest, '.') || !RecordKinds::mayRead($relation->getRelated()::class, $this->user)) {
            return $field;
        }

        return $relation_name . '.' . (new Fields($relation->getRelated()::class, $this->user))->columnFor($rest);
    }

    private function resolveRelated(array $condition, string $key): mixed
    {
        $relation = Fields::relationOf($this->class, $condition[$key]);

        if ($relation === null) {
            $roads = $this->roadsTo($condition[$key]);

            return $roads === null ? $condition : $this->resolveOne($this->alongRoads($condition, $key, $roads));
        }

        if (is_array($condition['where'] ?? null) && array_is_list($condition['where'])) {
            $inner = new self($relation->getRelated()::class, $this->user);
            $condition['where'] = $inner->resolve($condition['where']);
            array_push($this->read_as, ...$inner->readAs());
        }

        return $condition;
    }

    /**
     * The roads to a kind named instead of a relation, or null when the name is
     * no kind, or one this kind has no road to.
     *
     * @return array<int, array<int, string>>|null
     */
    private function roadsTo(string $name): ?array
    {
        $target = Paths::kindCalled($name);

        if ($target === null || !RecordKinds::isReadable($target) || !RecordKinds::mayRead($target, $this->user)) {
            return null;
        }

        $roads = $this->roadsBetween($target);

        if ($roads === []) {
            return null;
        }

        $this->read_as[] = RecordKinds::plural($this->class) . ' met ' . RecordKinds::noun($target) . ': via '
            . implode(' of via ', array_map(fn (array $road) => Paths::inWords($this->class, $road), $roads));

        return $roads;
    }

    /**
     * The roads to a kind that the whole read layer goes along, so a count per
     * klant and the drill-down into one klant agree. To a kind that holds
     * records (a klant, a machine, a project) every road, as each is another
     * way the record belongs to it; to any other (a medewerker on an
     * afspraak: monteur or eigenaar) the shortest, as each road is another
     * meaning, named under gelezen_als.
     *
     * @param  class-string<Model>  $target
     * @return array<int, array<int, string>>
     */
    private function roadsBetween(string $target): array
    {
        if (in_array($target, RecordKinds::HOLDERS, true)) {
            return Paths::every($this->class, $target, $this->user);
        }

        return Paths::between($this->class, $target, $this->user) ?: array_slice(Paths::every($this->class, $target, $this->user), 0, 1);
    }

    /**
     * A "has" along every road, as "has" one of them; a "count" along one road
     * of one step, which is a relation under another name.
     *
     * @param  array<int, array<int, string>>  $roads
     */
    private function alongRoads(array $condition, string $key, array $roads): array
    {
        if ($key === 'count') {
            if (count($roads) > 1 || count($roads[0]) > 1) {
                throw new Refusal('Tellen gaat over een eigen relatie van een ' . RecordKinds::noun($this->class) . '. '
                    . 'Naar ' . $condition['count'] . ' gaat het via ' . implode(' of ', array_map(fn ($road) => implode('.', $road), $roads))
                    . ': tel daar een stap van, of gebruik "has".');
            }

            return [...$condition, 'count' => $roads[0][0]];
        }

        $along = array_map(function (array $road) use ($condition) {
            $step = array_filter(['has' => array_pop($road), 'where' => $condition['where'] ?? null], fn ($entry) => $entry !== null);

            while ($road !== []) {
                $step = ['has' => array_pop($road), 'where' => [$step]];
            }

            return $step;
        }, $roads);

        $not = $condition['not'] ?? null;

        if (count($along) === 1) {
            return array_filter([...$along[0], 'not' => $not], fn ($entry) => $entry !== null);
        }

        return array_filter(['or' => $along, 'not' => $not], fn ($entry) => $entry !== null);
    }

    /** The values of an "=", "!=" or "in" on a short text field, each read as what the records hold. */
    private function resolveValues(array $condition): array
    {
        if (!is_string($condition['field'] ?? null) || !array_key_exists('value', $condition)) {
            return $condition;
        }

        $op = strtolower(trim((string) ($condition['op'] ?? '=')));
        $fields = $this->fields;
        $column = $condition['field'];

        if (!in_array($op, ['=', '!=', 'in'], true)) {
            return $condition;
        }

        if (str_contains($column, '.')) {
            [$relation_name, $column] = explode('.', $column, 2);
            $relation = Fields::relationOf($this->class, $relation_name);

            if ($relation === null || str_contains($column, '.') || !RecordKinds::mayRead($relation->getRelated()::class, $this->user)) {
                return $condition;
            }

            $fields = new Fields($relation->getRelated()::class, $this->user);
        }

        $values = $op === 'in' ? $condition['value'] : [$condition['value']];

        if (!$this->isWord($fields, $column) || !is_array($values) || !array_is_list($values)) {
            return $condition;
        }

        $resolved = array_map(
            fn ($value) => is_string($value) && trim($value) !== '' ? $this->resolveValue($fields, $column, $value) : $value,
            $values,
        );
        $condition['value'] = $op === 'in' ? array_values(array_unique($resolved)) : $resolved[0];

        return $condition;
    }

    /** A short text column this person may read: a name, a city, a status, not a description. */
    private function isWord(Fields $fields, string $column): bool
    {
        return isset($fields->columns()[$column])
            && $fields->refusal($column) === null
            && $fields->type($column) === 'text'
            && in_array($fields->columns()[$column], ['varchar', 'char', 'enum', 'set'], true);
    }

    private function resolveValue(Fields $fields, string $column, string $value): string
    {
        $query = RecordKinds::query($fields->class, $this->user);
        $qualified = $query->qualifyColumn($column);

        if ((clone $query)->where($qualified, $value)->exists()) {
            return $value;
        }

        $found = self::valuesOf((clone $query)->where($qualified, 'like', SearchTerm::like(self::likeTerm($value))), $qualified, $column);

        if ($found === []) {
            $wrapped = $query->getQuery()->getGrammar()->wrap($qualified);
            $found = self::valuesOf((clone $query)->whereRaw('SOUNDEX(' . $wrapped . ') = SOUNDEX(?)', [$value]), $qualified, $column);
        }

        $label = RecordKinds::noun($fields->class) . ' ' . mb_strtolower($fields->label($column));

        if (count($found) === 1) {
            $this->read_as[] = $label . ' "' . $value . '" gelezen als "' . $found[0] . '"';

            return $found[0];
        }

        if ($found !== []) {
            throw new Refusal('Geen ' . $label . ' is precies "' . $value . '"; wel "' . implode('", "', array_slice($found, 0, 5)) . '"'
                . (count($found) > 5 ? ' en meer' : '') . '. Kies wat bedoeld is (meer dan één met "in"), of "like" voor alles met "'
                . $value . '" erin.');
        }

        return $value;
    }

    /** @return array<int, string> */
    private static function valuesOf(Builder $query, string $qualified, string $column): array
    {
        return $query->reorder()->select($qualified)->distinct()->limit(6)->pluck($column)
            ->map(fn ($found) => $found instanceof \BackedEnum ? $found->value : $found)
            ->filter(fn ($found) => is_scalar($found) && trim((string) $found) !== '')
            ->map(fn ($found) => (string) $found)->values()->all();
    }

    public function count(Builder $query): int
    {
        return (clone $query)->count();
    }

    /** The total of one numeric field over every matching record. */
    public function sum(Builder $query, string $field): float|int
    {
        $this->checkSummable($field);

        if ($this->fields->isMeasure($field)) {
            return round(array_sum(array_filter($this->measured($query, $field), 'is_numeric')), 2);
        }

        $total = (clone $query)->sum($query->qualifyColumn($field));

        return $total + 0;
    }

    /**
     * How many there are per value of one field, with the total of a numeric
     * field or a measure per group when asked: the largest total first then, the
     * largest group otherwise. A foreign key comes back named.
     *
     * @return array{groups: array<int, array<string, mixed>>, more: bool, total: int}
     */
    public function group(Builder $query, string $field, ?string $sum = null, bool $members = false): array
    {
        if ($sum !== null) {
            $this->checkSummable($sum);
        }

        $field = $this->groupPath($field);
        $grouped = $this->groupsOf($query, $field, $sum);

        return $members ? $this->withMembers($query, $field, $grouped) : $grouped;
    }

    /**
     * Who is in each group, by name: "welke rollen hebben we en wie heeft
     * welke" was thirteen reads, one per role, or a spreadsheet nobody asked
     * for. Hooguit MAX_MEMBERS per group and MAX_ALL_MEMBERS in all, the small
     * groups whole; the members come from the same query as the counts, so
     * nobody is named who could not be counted.
     *
     * @param  array{groups: array<int, array<string, mixed>>, more: bool, total: int}  $grouped
     * @return array{groups: array<int, array<string, mixed>>, more: bool, total: int}
     */
    private function withMembers(Builder $query, string $field, array $grouped): array
    {
        $sizes = array_map(fn (array $group) => (int) $group['aantal'], $grouped['groups']);
        $each = self::MAX_MEMBERS;

        while ($each > 1 && array_sum(array_map(fn (int $size) => min($size, $each), $sizes)) > self::MAX_ALL_MEMBERS) {
            $each--;
        }

        foreach ($grouped['groups'] as $index => $group) {
            $value = $group[$this->groupKey($field)] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $in = clone $query;

            match (true) {
                $this->fields->isState($field) => $this->applyState($in, $field, '=', $value),
                $this->leadsThroughARelation($field) => $this->narrowToTarget($in, $field, $value),
                default => $in->where($in->qualifyColumn($field), $value),
            };

            $found = $in->reorder()->limit($each)->get();
            $grouped['groups'][$index]['namen'] = $found->map(fn (Model $record) => mb_strimwidth(self::nameOf($record), 0, 60, '…'))->all();

            if ($group['aantal'] > $found->count()) {
                $grouped['groups'][$index]['en_nog'] = $group['aantal'] - $found->count();
            }
        }

        return $grouped;
    }

    /** The records whose path reaches this target: the record at the end by key, or the value of the column there. */
    private function narrowToTarget(Builder $query, string $path, mixed $value): void
    {
        if (str_contains($path, self::ROAD_SEPARATOR)) {
            $query->where(function (Builder $any) use ($path, $value) {
                foreach (explode(self::ROAD_SEPARATOR, $path) as $road) {
                    $any->orWhere(fn (Builder $along) => $this->narrowToTarget($along, $road, $value));
                }
            });

            return;
        }

        [$relations, $column] = $this->walk($path);

        $query->whereHas(implode('.', $relations), fn (Builder $target) => $column === null
            ? $target->whereKey($value)
            : $target->where($target->qualifyColumn($column), $value));
    }

    /** @return array{groups: array<int, array<string, mixed>>, more: bool, total: int} */
    private function groupsOf(Builder $query, string $field, ?string $sum): array
    {
        if ($this->leadsThroughARelation($field)) {
            return $this->groupedThrough($query, $field, $sum);
        }

        if ($this->fields->isState($field)) {
            return $this->stateGroups($query, $field, $sum);
        }

        self::checkGroupable($this->fields, $field);

        $rows = $sum !== null && $this->fields->isMeasure($sum)
            ? $this->measuredGroups($query, $field, $sum)
            : $this->countedGroups($query, $field, $sum);

        $total = $rows->count();
        $more = $total > self::MAX_GROUPS;
        $rows = $rows->take(self::MAX_GROUPS);

        $names = $this->namesFor($field, $rows->pluck('value')->filter(fn ($value) => $value !== null)->all(), pointed_at: true);

        $groups = $rows->map(function ($row) use ($field, $names, $sum) {
            $group = [$field => $row->value];

            if ($row->value === null || $row->value === '') {
                $group['naam'] = '(leeg)';
            } elseif (isset($names[$row->value])) {
                $group['naam'] = $names[$row->value];
            }

            $group['aantal'] = (int) $row->aantal;

            if ($sum !== null) {
                $group['totaal_' . $sum] = $row->totaal === null ? 0 : $row->totaal + 0;
            }

            return $group;
        })->values()->all();

        return ['groups' => $groups, 'more' => $more, 'total' => $total];
    }

    /**
     * Per value of a state, each counted by its own scope.
     *
     * @return array{groups: array<int, array<string, mixed>>, more: bool, total: int}
     */
    private function stateGroups(Builder $query, string $field, ?string $sum): array
    {
        $groups = [];

        foreach ($this->fields->state($field)->values() as $value) {
            $in = (clone $query);
            $this->applyState($in, $field, '=', $value);
            $count = $this->count($in);

            if ($count > 0) {
                $groups[] = [$field => $value, 'aantal' => $count, ...($sum === null ? [] : ['totaal_' . $sum => $this->sum($in, $sum)])];
            }
        }

        usort($groups, fn (array $a, array $b) => $sum === null ? $b['aantal'] <=> $a['aantal'] : $b['totaal_' . $sum] <=> $a['totaal_' . $sum]);

        return ['groups' => $groups, 'more' => false, 'total' => count($groups)];
    }

    /**
     * A kind named where a group path belongs ("klant" for storingen): its first
     * road. Where there are more, readAs() names them all, so the answer can say
     * which one it went by and the next question can take another.
     */
    private function groupPath(string $field): string
    {
        $field = $this->fieldFor($field);

        if (isset($this->fields->columns()[$field]) || $this->fields->isMeasure($field) || $this->fields->isState($field)
            || $this->leadsThroughARelation($field)) {
            return $field;
        }

        /**
         * A path written from another kind ("serviceOrders.customer" while
         * counting werkbonnen) means its rest, from here: the werkbonnen per klant.
         */
        if (str_contains($field, '.')) {
            $rest = explode('.', $field, 2)[1];
            $repaired = $this->groupPath($rest);

            if ($repaired !== $rest || isset($this->fields->columns()[$rest]) || $this->leadsThroughARelation($rest) || $this->fields->isState($rest)) {
                $this->read_as[] = 'per "' . $field . '" gelezen als per "' . $repaired . '"';

                return $repaired;
            }
        }

        /** A field of a kind reached along its roads: "klant.city" on uren is per plaats of the klant. */
        [$kind, $column] = str_contains($field, '.') ? explode('.', $field, 2) : [$field, null];

        if (($roads = $this->roadsTo($kind)) === null) {
            return $field;
        }

        array_pop($this->read_as);

        if (!in_array(Paths::kindCalled($kind), RecordKinds::HOLDERS, true)) {
            $others = array_map(fn (array $road) => Paths::inWords($this->class, $road), array_slice($roads, 1));
            $this->read_as[] = 'per ' . $field . ' via ' . Paths::inWords($this->class, $roads[0])
                . ($others === [] ? '' : ' (kan ook via ' . implode(' of ', $others) . ')');

            return implode('.', [...$roads[0], ...($column === null ? [] : [$column])]);
        }

        $this->read_as[] = count($roads) === 1
            ? 'per ' . $field . ' via ' . Paths::inWords($this->class, $roads[0])
            : 'per ' . $field . ' langs alles waar een ' . RecordKinds::noun($this->class) . ' aan hangt ('
                . implode(', ', array_unique(array_map(fn (array $road) => explode(' → ', Paths::inWords($this->class, $road))[0], $roads)))
                . '), één keer per ' . $field . ', en bij elke ' . $field . ' die hij zo bereikt';

        return implode(self::ROAD_SEPARATOR, array_map(fn (array $road) => implode('.', [...$road, ...($column === null ? [] : [$column])]), $roads));
    }

    /**
     * The name a group's value goes under: the path itself, or for a kind
     * reached along several roads the kind ("klant_id"), as no one road is it.
     */
    private function groupKey(string $path): string
    {
        if (!str_contains($path, self::ROAD_SEPARATOR)) {
            return $path;
        }

        [$relations, $column] = $this->walk(explode(self::ROAD_SEPARATOR, $path)[0]);
        $class = $this->class;

        foreach ($relations as $relation) {
            $class = Fields::relationOf($class, $relation)->getRelated()::class;
        }

        return RecordKinds::noun($class) . ($column === null ? '_id' : '.' . $column);
    }

    /** Whether a field of a kind can be grouped on: readable, stored, and with values that recur. */
    private static function checkGroupable(Fields $fields, string $field): void
    {
        $fields->check($field);

        if ($fields->isMeasure($field)) {
            throw new Refusal('Groeperen gaat niet op een berekend veld; tel het per groep op met sum, of filter erop met where.');
        }

        if ($fields->type($field) === 'moment') {
            throw new Refusal('Groeperen op een tijdstip ("' . $field . '") geeft één groep per seconde. Kies een ander veld.');
        }

        if ($fields->isUnique($field)) {
            throw new Refusal('Groeperen op een uniek veld ("' . $field . '") geeft een lijst — gebruik link.');
        }
    }

    /** Whether a group path starts with a relation of this kind ("executingUsers", "serviceOrders.customer", "customer.city") rather than naming its own column. */
    private function leadsThroughARelation(string $path): bool
    {
        return Fields::relationOf($this->class, explode('.', explode(self::ROAD_SEPARATOR, $path)[0])[0]) !== null;
    }

    /**
     * Per related record, or per value of a related record's field: the
     * afspraken per monteur, the uren per klant through the werkbon, the
     * werkbonnen per machine through the keuringen. A record counts once in
     * every group it reaches, so an afspraak with two monteurs counts for both;
     * a record that reaches none this person may see is the group "(geen, of
     * niet zichtbaar)". Worked out per record,
     * over at most MAX_MEASURED, every step read through its own kind's
     * visibility.
     *
     * @return array{groups: array<int, array<string, mixed>>, more: bool, total: int}
     */
    private function groupedThrough(Builder $query, string $path, ?string $sum): array
    {
        $walks = array_map(fn (string $road) => $this->walk($road), explode(self::ROAD_SEPARATOR, $path));
        $model = $query->getModel();
        $keys = $this->keysOfAtMostMeasured($query, 'Per "' . $path . '" tel');

        $visible = fn ($relation) => RecordKinds::constrain($relation->getQuery(), $this->user);
        $named = fn ($relation) => null;
        $loads = [];

        foreach ($walks as [$relations, $column]) {
            foreach (array_keys($relations) as $step) {
                $path = implode('.', array_slice($relations, 0, $step + 1));
                $loads[$path] = $column === null && $this->onlyOnes($relations, $step) ? ($loads[$path] ?? $named) : $visible;
            }
        }

        $records = $model->newQuery()->whereKey($keys)->with($loads)->get();
        $values = match (true) {
            $sum === null => [],
            $this->fields->isMeasure($sum) => $this->fields->measure($sum)->of($records, $this->user),
            default => $records->mapWithKeys(fn (Model $record) => [$record->getKey() => $record->getAttribute($sum)])->all(),
        };
        $groups = [];

        foreach ($records as $record) {
            $targets = collect();

            foreach ($walks as [$relations, $column]) {
                $reached = collect([$record]);

                foreach ($relations as $relation) {
                    $reached = $reached->flatMap(fn (Model $from) => collect([$from->getRelation($relation)])->flatten()->filter());
                }

                $targets = $targets->merge($reached->mapWithKeys(fn (Model $target) => $column === null
                    ? ['k' . $target->getKey() => [$target->getKey(), $target]]
                    : [($value = $target->getRawOriginal($column)) === null ? '' : 'v' . $value => [$value, null]]));
            }

            /** Without a value along one road and with one along another, it has that value. */
            if ($targets->count() > 1) {
                $targets->forget('');
            }

            foreach ($targets->isEmpty() ? ['' => [null, null]] : $targets->all() as $group => [$value, $target]) {
                $groups[$group] ??= ['value' => $value, 'target' => $target, 'aantal' => 0, 'totaal' => 0.0];
                $groups[$group]['aantal']++;
                $groups[$group]['totaal'] += is_numeric($values[$record->getKey()] ?? null) ? $values[$record->getKey()] : 0;
            }
        }

        $sorted = collect($groups)->sortByDesc($sum === null ? 'aantal' : 'totaal')->values();

        return [
            'groups' => $sorted->take(self::MAX_GROUPS)->map(fn (array $group) => array_filter([
                $this->groupKey($path) => $group['value'],
                'naam' => $group['target'] === null ? ($group['value'] === null ? self::NO_GROUP : null) : self::nameOf($group['target']),
                'aantal' => $group['aantal'],
                ...($sum === null ? [] : ['totaal_' . $sum => round($group['totaal'], 2)]),
            ], fn ($entry) => $entry !== null))->all(),
            'more' => $sorted->count() > self::MAX_GROUPS,
            'total' => $sorted->count(),
        ];
    }

    /**
     * Whether every step of a path from this one on gives one record: then the
     * group is the record its visible start names, as its screen shows it (a
     * storing's machine's klant), and not a record the scope of that kind
     * keeps back. A step to many is read through its own kind's visibility.
     *
     * @param  array<int, string>  $relations
     */
    private function onlyOnes(array $relations, int $from): bool
    {
        $class = $this->class;

        foreach ($relations as $index => $name) {
            $relation = Fields::relationOf($class, $name);

            if ($index >= $from && ($relation === null || !Fields::isToOne($relation))) {
                return false;
            }

            $class = $relation->getRelated()::class;
        }

        return true;
    }

    /**
     * A group path checked step by step: up to three relations (storingen per
     * productsoort is machine, product, soort), each to a kind
     * this person may read, and at the end a relation or a readable field of
     * the last kind reached.
     *
     * @return array{0: array<int, string>, 1: ?string}
     */
    private function walk(string $path): array
    {
        $class = $this->class;
        $relations = [];
        $steps = explode('.', $path);

        foreach ($steps as $index => $step) {
            $fields = new Fields($class, $this->user);

            if (Fields::relationOf($class, $step) === null && $index === count($steps) - 1 && $relations !== []) {
                /** A merk's name is the merk: unique, so grouped per record and not refused as a list. */
                if (isset($fields->columns()[$step]) && $fields->isUnique($step)) {
                    $fields->check($step);

                    return [$relations, null];
                }

                self::checkGroupable($fields, $step);

                return [$relations, $step];
            }

            if (count($relations) === 3) {
                throw new Refusal('Groeperen gaat hoogstens drie relaties ver, zoals "asset.product.productType".');
            }

            $class = $fields->relation($step)->getRelated()::class;
            $relations[] = $step;
        }

        return [$relations, null];
    }

    /** How a record is called in a group: as its timeline calls it, else by its name, title or number. */
    public static function nameOf(Model $record): string
    {
        $label = method_exists($record, 'historyLabel') ? $record->historyLabel() : null;
        $name = collect(Fields::NAME_COLUMNS)
            ->map(fn (string $column) => $record->getAttribute($column))
            ->first(fn ($value) => is_scalar($value) && trim((string) $value) !== '');

        /**
         * The timeline says "Merk Bananen" to tell its entries apart; beside the
         * soort it is read as the name, and the merk was called "Merk Bananen".
         */
        if (is_string($label) && trim($label) !== '' && $label !== ucfirst(RecordKinds::noun($record::class)) . ' ' . $name) {
            return $label;
        }

        if ($name !== null) {
            return (string) $name;
        }

        return RecordKinds::noun($record::class) . ' #' . $record->getKey();
    }

    /**
     * Per value, counted by the database: the largest total first when there is
     * one to add up, the largest group otherwise.
     *
     * @return Collection<int, object{value: mixed, aantal: int, totaal?: mixed}>
     */
    private function countedGroups(Builder $query, string $field, ?string $sum): Collection
    {
        $qualified = $query->qualifyColumn($field);
        $grammar = $query->getQuery()->getGrammar();

        return (clone $query)->reorder()->toBase()
            ->select([$qualified . ' as value'])
            ->selectRaw('count(*) as aantal')
            ->when($sum !== null, fn ($q) => $q->selectRaw('sum(' . $grammar->wrap($query->qualifyColumn($sum)) . ') as totaal'))
            ->groupBy($qualified)
            ->orderByDesc($sum === null ? 'aantal' : 'totaal')
            ->limit(self::MAX_GROUPS + 1)
            ->get();
    }

    /**
     * Per value, with a measure added up: worked out per record, the only way a
     * measure can be, then totalled per value of the field, largest first. The
     * hours per monteur, the contract value per customer.
     *
     * @return Collection<int, object{value: mixed, aantal: int, totaal: float}>
     */
    private function measuredGroups(Builder $query, string $field, string $sum): Collection
    {
        $measured = $this->measured($query, $sum);
        $model = $query->getModel();
        $values = $model->newQuery()->whereKey(array_keys($measured))->toBase()
            ->pluck($model->qualifyColumn($field), $model->qualifyColumn($model->getKeyName()));
        $groups = [];

        foreach ($values as $id => $value) {
            $group = $value === null ? '' : 'v' . $value;
            $groups[$group] ??= (object) ['value' => $value, 'aantal' => 0, 'totaal' => 0.0];
            $groups[$group]->aantal++;
            $groups[$group]->totaal += is_numeric($measured[$id] ?? null) ? $measured[$id] : 0;
        }

        return collect($groups)
            ->each(fn (object $group) => $group->totaal = round($group->totaal, 2))
            ->sortByDesc('totaal')
            ->values()
            ->take(self::MAX_GROUPS + 1);
    }

    /**
     * The names of the records some foreign key values point at, for the ones
     * this person may see; the others stay a number. With $pointed_at the ids
     * come from records this person sees, and the name comes along as on the
     * screen of that record: a monteur's werkbon shows its klant, though he
     * may not open the klant. Never for ids the model typed itself.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int|string, string>
     */
    public function namesFor(string $field, array $ids, bool $pointed_at = false): array
    {
        $source = $this->fields->nameSource($field);

        if ($source === null || $ids === []) {
            return [];
        }

        [$relation_name, $display] = $source;
        $relation = Fields::relationOf($this->class, $relation_name);

        if ($relation === null) {
            return [];
        }

        $related = $relation->getRelated()::class;

        if (!$this->mayName($related, $display)) {
            return [];
        }

        $owner_key = method_exists($relation, 'getOwnerKeyName') ? $relation->getOwnerKeyName() : $relation->getRelated()->getKeyName();

        return self::named($related, $this->user, $pointed_at)
            ->whereIn($relation->getRelated()->qualifyColumn($owner_key), $ids)
            ->get()
            ->mapWithKeys(fn (Model $model) => [$model->getAttribute($owner_key) => (string) $model->getAttribute($display)])
            ->all();
    }

    /**
     * Where the names of a kind come from: the records this person may see, or
     * with $pointed_at every record of a kind they may read at all, since the
     * one asked for is named on a record they see (see namesFor).
     *
     * @param  class-string<Model>  $related
     */
    public static function named(string $related, User $user, bool $pointed_at): Builder
    {
        return $pointed_at ? $related::query() : RecordKinds::query($related, $user);
    }

    /**
     * The names behind the foreign keys of one record (one this person sees), as column => name, with
     * one query per kind of record pointed at rather than one per column: a
     * werkbon's creator, closer and planner are all medewerkers.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public function namesOf(array $values): array
    {
        $wanted = [];

        foreach ($this->fields->nameSources() as $column => [$relation_name, $display]) {
            if (!isset($values[$column]) || !is_scalar($values[$column])) {
                continue;
            }

            $relation = Fields::relationOf($this->class, $relation_name);

            if ($relation === null) {
                continue;
            }

            $related = $relation->getRelated()::class;
            $owner_key = method_exists($relation, 'getOwnerKeyName') ? $relation->getOwnerKeyName() : $relation->getRelated()->getKeyName();
            $wanted[$related . '|' . $owner_key . '|' . $display][$column] = $values[$column];
        }

        $names = [];

        foreach ($wanted as $group => $columns) {
            [$related, $owner_key, $display] = explode('|', $group);

            if (!$this->mayName($related, $display)) {
                continue;
            }

            $found = self::named($related, $this->user, true)
                ->whereIn((new $related)->qualifyColumn($owner_key), array_values(array_unique($columns)))
                ->get()
                ->mapWithKeys(fn (Model $model) => [$model->getAttribute($owner_key) => (string) $model->getAttribute($display)]);

            foreach ($columns as $column => $value) {
                if (isset($found[$value])) {
                    $names[$column] = $found[$value];
                }
            }
        }

        return $names;
    }

    /**
     * The sentence shown above an overview page, made from the conditions
     * themselves so it can never say something the filter does not do.
     */
    public function describe(array $conditions): string
    {
        $plural = ucfirst(RecordKinds::plural($this->class));
        $parts = $this->describeParts($conditions);

        return $parts === '' ? $plural : $plural . ' ' . $parts;
    }

    /** The conditions as the end of a sentence: "waarbij ... en waarbij ...". */
    private function describeParts(array $conditions): string
    {
        $parts = array_map(fn ($condition) => $this->describeOne($condition), $conditions);

        if ($parts === []) {
            return '';
        }

        $last = array_pop($parts);

        return $parts === [] ? $last : implode(', ', $parts) . ' en ' . $last;
    }

    private static function checkList(mixed $conditions): void
    {
        if (!is_array($conditions) || !array_is_list($conditions)) {
            throw new Refusal('Geef de voorwaarden als een lijst: [{"field": ..., "op": ..., "value": ...}].');
        }

        if (count($conditions) > self::MAX_CONDITIONS) {
            throw new Refusal('Hoogstens ' . self::MAX_CONDITIONS . ' voorwaarden tegelijk. Een lijst van nummers past in één '
                . 'voorwaarde met "in", eventueel met "not": true.');
        }
    }

    private function applyOne(Builder $query, mixed $condition): void
    {
        if (!is_array($condition) || array_is_list($condition)) {
            throw new Refusal('Elke voorwaarde is een object, bijvoorbeeld {"field": "city", "op": "=", "value": "Tiel"} of {"has": "events", "not": true}.');
        }

        $unknown = array_diff(array_keys($condition), ['field', 'op', 'value', 'has', 'not', 'count', 'where', 'or', 'text']);

        if ($unknown !== []) {
            throw new Refusal('Onbekend in een voorwaarde: ' . implode(', ', $unknown) . '. Gebruik field, op en value, has en not, '
                . 'count met where, op en value, of or met een lijst voorwaarden.');
        }

        if (isset($condition['count'])) {
            $this->applyCount($query, $condition);

            return;
        }

        if (isset($condition['text'])) {
            $this->applyText($query, $condition);

            return;
        }

        $condition = self::throughHas($condition);

        if (isset($condition['has'])) {
            $this->applyHas($query, $condition);

            return;
        }

        if (isset($condition['where'])) {
            throw new Refusal('"where" binnen een voorwaarde hoort bij "has" of "count": {"has": "customer", "where": [...]}.');
        }

        $not = self::yesOrNo($condition['not'] ?? false);

        if ($not === null) {
            throw new Refusal('"not" is ja of nee; geef true of false.');
        }

        if ($not) {
            $query->whereNot(fn (Builder $turned) => $this->applyAsGiven($turned, $condition));

            return;
        }

        $this->applyAsGiven($query, $condition);
    }

    /**
     * Every word somewhere in the kind's text fields: "subsidie" in the title of
     * a mijlpaal, "lekkage" in the omschrijving of a storing. People name the
     * thing, not the field it is in.
     */
    private function applyText(Builder $query, array $condition): void
    {
        $words = self::wordsOf($condition['text']);
        $columns = $this->fields->searchable();
        $not = self::yesOrNo($condition['not'] ?? false);

        if ($words === [] || $not === null) {
            throw new Refusal('{"text": "..."} zoekt een woord of nummer van minstens twee tekens, eventueel met "not": true.');
        }

        if ($columns === []) {
            throw new Refusal('Een ' . RecordKinds::noun($this->class) . ' heeft geen tekstvelden om in te zoeken.');
        }

        $every = function (Builder $all) use ($words, $columns) {
            foreach ($words as $word) {
                $all->where(function (Builder $any) use ($word, $columns) {
                    foreach ($columns as $column) {
                        $any->orWhere($any->qualifyColumn($column), 'like', SearchTerm::like($word));
                    }
                });
            }
        };

        $not ? $query->whereNot($every) : $query->where($every);
    }

    /**
     * The words of a search worth matching, at most four: "de subsidie" is
     * subsidie, the little words would match everything.
     *
     * @return array<int, string>
     */
    public static function wordsOf(mixed $text): array
    {
        $words = preg_split('/\s+/', mb_strtolower(trim(is_scalar($text) ? (string) $text : '')));

        return array_slice(array_values(array_filter(
            $words,
            fn (string $word) => mb_strlen($word) >= 2 && !in_array($word, ['de', 'het', 'een', 'van', 'en', 'op', 'in', 'bij', 'voor', 'aan', 'te', 'met', 'is', 'al'], true),
        )), 0, 4);
    }

    /**
     * A field two relations away, "product.brand.name", as the "has" it means:
     * {"has": "product", "where": [{"field": "brand.name", ...}]}, with its "not"
     * on the "has" ("has none"), which is the same exact complement. The model
     * reaches for the path every time it wants a machine's brand, and a refusal
     * cost it a round each time.
     */
    private static function throughHas(array $condition): array
    {
        if (isset($condition['has']) || isset($condition['or']) || !is_string($condition['field'] ?? null)
            || substr_count($condition['field'], '.') < 2) {
            return $condition;
        }

        [$relation, $rest] = explode('.', $condition['field'], 2);

        return array_filter([
            'has' => $relation,
            'where' => [['field' => $rest, ...array_intersect_key($condition, array_flip(['op', 'value']))]],
            'not' => $condition['not'] ?? null,
        ], fn ($entry) => $entry !== null);
    }

    /** A field or an "or", before any "not" turns it around. */
    private function applyAsGiven(Builder $query, array $condition): void
    {
        if (array_key_exists('or', $condition)) {
            $this->applyOr($query, $condition);

            return;
        }

        if (!isset($condition['field']) || !is_string($condition['field'])) {
            throw new Refusal('Een voorwaarde heeft een "field", een "has", een "count" of een "or" nodig.');
        }

        $op = $this->op($condition);
        $value = $condition['value'] ?? null;

        if (str_contains($condition['field'], '.')) {
            [$relation_name, $column] = $this->splitRelationField($condition['field']);
            $relation = $this->fields->relation($relation_name);
            $related = $relation->getRelated()::class;
            $related_fields = new Fields($related, $this->user);

            if ($related_fields->isState($column)) {
                $this->applyHas($query, ['has' => $relation_name, 'where' => [['field' => $column, 'op' => $op, 'value' => $value]]]);

                return;
            }

            $related_fields->check($column);

            if ($related_fields->isMeasure($column)) {
                throw new Refusal('Een berekend veld ("' . $column . '") gaat alleen over de soort zelf, niet via een relatie.');
            }

            $this->validateValue($related_fields, $column, $op, $value);

            $query->whereHas($relation_name, function (Builder $inner) use ($related_fields, $column, $op, $value) {
                RecordKinds::constrain($inner, $this->user);
                $this->compare($inner, $related_fields, $column, $op, $value);
            });

            return;
        }

        if ($this->fields->isState($condition['field'])) {
            $this->applyState($query, $condition['field'], $op, $value);

            return;
        }

        $this->fields->check($condition['field']);
        $this->validateValue($this->fields, $condition['field'], $op, $value);
        $this->compare($query, $this->fields, $condition['field'], $op, $value);
    }

    /**
     * A state (State) with one of its values: the record is in it or not, as
     * the model's own scope decides, so "not" and "!=" are its exact opposite.
     */
    private function applyState(Builder $query, string $field, string $op, mixed $value): void
    {
        $state = $this->fields->state($field);

        if (!in_array($op, ['=', '!=', 'in'], true)) {
            throw new Refusal('"' . $field . '" is een toestand: gebruik =, != of in, met ' . $state->choices() . '.');
        }

        $values = [];

        foreach ($op === 'in' && is_array($value) ? $value : [$value] as $word) {
            $values[] = $state->valueFor(is_scalar($word) ? $word : '')
                ?? throw new Refusal('"' . $field . '" van een ' . RecordKinds::noun($this->class) . ' is ' . $state->choices() . '; "'
                    . (is_scalar($word) ? $word : '?') . '" hoort daar niet bij.');
        }

        $key = $query->getModel()->getQualifiedKeyName();
        $inside = $state->apply($query->getModel()->newQuery()->select($key), $values);

        $op === '!=' ? $query->whereNotIn($key, $inside) : $query->whereIn($key, $inside);
    }

    /**
     * Whether any of these conditions is on a measure: one worked out per record,
     * over every record of the kind, which a condition on related records cannot
     * narrow first.
     *
     * @param  array<int, mixed>  $conditions
     */
    public function measuresAny(array $conditions): bool
    {
        return array_filter($conditions, fn ($condition) => $this->isMeasured($condition)) !== [];
    }

    private function isMeasured(mixed $condition): bool
    {
        return is_array($condition) && !isset($condition['has']) && is_string($condition['field'] ?? null)
            && $this->fields->isMeasure($condition['field']);
    }

    /** Keeps the records whose measure meets the condition, worked out over what is left. */
    private function applyMeasure(Builder $query, array $condition): void
    {
        $unknown = array_diff(array_keys($condition), ['field', 'op', 'value']);

        if ($unknown !== []) {
            throw new Refusal('Onbekend in een voorwaarde: ' . implode(', ', $unknown) . '. Gebruik field, op en value.');
        }

        $field = $condition['field'];
        $this->fields->check($field);
        $op = $this->op($condition);
        $value = $condition['value'] ?? null;
        $this->validateValue($this->fields, $field, $op, $value);

        $values = $this->measured($query, $field);
        $keep = array_keys(array_filter($values, fn ($measured) => self::meets($measured, $op, $value)));

        $query->whereKey($keep);
    }

    /**
     * The measure for every record the query finds, by key; refused past
     * MAX_MEASURED, since each one is worked out on its own.
     *
     * @return array<int|string, int|float|null>
     */
    private function measured(Builder $query, string $field): array
    {
        $keys = $this->keysOfAtMostMeasured($query, 'Voor "' . $this->fields->label($field) . '" reken');

        return $this->fields->measure($field)->of($query->getModel()->newQuery()->whereKey($keys)->get(), $this->user);
    }

    /**
     * The keys of the matching records, for work done per record; refused past
     * MAX_MEASURED, with what was asked ("Voor "Geplande uren" reken") leading
     * the sentence.
     *
     * @return array<int, int|string>
     */
    private function keysOfAtMostMeasured(Builder $query, string $asked): array
    {
        $model = $query->getModel();
        $keys = (clone $query)->reorder()->limit(self::MAX_MEASURED + 1)->pluck($model->qualifyColumn($model->getKeyName()));

        if ($keys->count() > self::MAX_MEASURED) {
            throw new Refusal($asked . ' ik elke ' . RecordKinds::noun($this->class) . ' apart na, en dit zijn er meer dan '
                . self::MAX_MEASURED . '. Beperk ze eerst met andere voorwaarden.');
        }

        return $keys->all();
    }

    private static function meets(int|float|null $measured, string $op, mixed $wanted): bool
    {
        if ($op === 'empty' || $op === 'filled') {
            return ($measured === null) === ($op === 'empty');
        }

        if ($measured === null) {
            return $op === '!=';
        }

        return match ($op) {
            'in' => in_array($measured + 0, array_map(fn ($entry) => $entry + 0, (array) $wanted)),
            '=' => $measured == $wanted + 0,
            '!=' => $measured != $wanted + 0,
            '<' => $measured < $wanted + 0,
            '>' => $measured > $wanted + 0,
            '<=' => $measured <= $wanted + 0,
            '>=' => $measured >= $wanted + 0,
            default => false,
        };
    }

    /**
     * How many related records a record has, optionally of a certain sort:
     * {"count": "tickets", "where": [{"field": "status", "op": "!=", "value": "Gesloten"}], "op": ">", "value": 3}.
     * The related records are counted through their own visibility, and the
     * conditions on them are checked like any other, against their own kind.
     */
    private function applyCount(Builder $query, array $condition): void
    {
        if (!is_string($condition['count']) || isset($condition['field']) || isset($condition['has']) || isset($condition['or'])) {
            throw new Refusal('Gebruik {"count": "<relatie>", "where": [...], "op": ">", "value": 3} los.');
        }

        if (array_key_exists('not', $condition)) {
            throw new Refusal('"not" past niet bij "count"; draai de vergelijking om ("<" in plaats van ">=").');
        }

        $relation = $this->fields->relation($condition['count']);
        $related = $this->deeper($relation->getRelated()::class);
        $op = $this->op($condition);
        $value = filter_var($condition['value'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $inner = $condition['where'] ?? [];

        if (!in_array($op, self::COUNT_OPS, true)) {
            throw new Refusal('Bij een aantal hoort ' . implode(' ', self::COUNT_OPS) . '.');
        }

        if ($value === false) {
            throw new Refusal('Bij "count" hoort als value een heel getal vanaf 0.');
        }

        if (!is_array($inner) || $related->measuresAny($inner)) {
            throw new Refusal('"where" bij "count" is een lijst met voorwaarden, zonder berekende velden.');
        }

        $query->whereHas($condition['count'], function (Builder $counted) use ($related, $inner) {
            $this->throughVisible($counted);
            $related->apply($counted, $inner);
        }, $op, $value);
    }

    /**
     * Has one (or, with not, none) of the related records, those meeting their
     * own conditions when given: a werkbon whose customer has no contract, an
     * hour registration on an appointment of a werkbon with a certain machine.
     * Each step is read through its own kind's visibility, as a count is.
     */
    /**
     * The related records a condition may look through: the ones this person
     * may see, and always themselves. A monteur may not read the list of
     * colleagues, so "my afspraken" through the monteurs of an afspraak found
     * nothing at all and was answered as "you have no afspraken"; matching only
     * yourself gives nothing away that is not yours.
     */
    private function throughVisible(Builder $query): void
    {
        if ($query->getModel() instanceof User && !$this->user->can('viewAny', User::class) && !$this->user->can('seeNames', User::class)) {
            $query->whereKey($this->user->getKey());

            return;
        }

        RecordKinds::constrain($query, $this->user);
    }

    private function applyHas(Builder $query, array $condition): void
    {
        if (!is_string($condition['has']) || isset($condition['field']) || isset($condition['op']) || isset($condition['or'])) {
            throw new Refusal('Gebruik {"has": "<relatie>"} los, met "where" voor voorwaarden op die records en "not": true voor "heeft er geen".');
        }

        $relation = $this->fields->relation($condition['has']);
        $related = $this->deeper($relation->getRelated()::class);
        $inner = $condition['where'] ?? [];

        if (!is_array($inner) || $related->measuresAny($inner)) {
            throw new Refusal('"where" bij "has" is een lijst met voorwaarden, zonder berekende velden.');
        }

        $not = self::yesOrNo($condition['not'] ?? false);

        if ($not === null) {
            throw new Refusal('"not" is ja of nee; geef true of false.');
        }

        $meets = function (Builder $inner_query) use ($related, $inner) {
            $this->throughVisible($inner_query);
            $related->apply($inner_query, $inner);
        };

        $not ? $query->whereDoesntHave($condition['has'], $meets) : $query->whereHas($condition['has'], $meets);
    }

    /**
     * At least one of these holds. An entry may itself be a list, whose
     * conditions then all hold: [{"or": [[a, b], c]}] is (a and b) or c.
     */
    private function applyOr(Builder $query, array $condition): void
    {
        $entries = $condition['or'];

        if (isset($condition['field']) || isset($condition['op']) || array_key_exists('value', $condition)) {
            throw new Refusal('Gebruik {"or": [...]} los, met de voorwaarden in de lijst, en eventueel "not": true.');
        }

        if (!is_array($entries) || !array_is_list($entries) || count($entries) < 2 || count($entries) > self::MAX_CONDITIONS) {
            throw new Refusal('Bij "or" hoort een lijst van 2 tot ' . self::MAX_CONDITIONS . ' voorwaarden, waarvan er één moet gelden.');
        }

        foreach ($entries as $entry) {
            if (is_array($entry) && array_is_list($entry)) {
                self::checkList($entry);

                if ($entry === []) {
                    throw new Refusal('Een lege lijst binnen "or" zegt niets; laat hem weg.');
                }
            }

            if ($this->measuresAny(is_array($entry) && array_is_list($entry) ? $entry : [$entry])) {
                throw new Refusal('Een berekend veld kan niet binnen "or"; zet het als losse voorwaarde ernaast.');
            }
        }

        $query->where(function (Builder $any) use ($entries) {
            foreach ($entries as $entry) {
                $any->orWhere(function (Builder $one) use ($entry) {
                    foreach (is_array($entry) && array_is_list($entry) ? $entry : [$entry] as $part) {
                        $this->applyOne($one, $part);
                    }
                });
            }
        });
    }

    /** @param  class-string<Model>  $class */
    private function deeper(string $class): self
    {
        if ($this->depth >= self::MAX_DEPTH) {
            throw new Refusal('Hoogstens ' . self::MAX_DEPTH . ' relaties diep. Zoek eerst de records van een tussenstap op en gebruik hun id\'s met "in".');
        }

        return new self($class, $this->user, $this->depth + 1);
    }

    private function op(array $condition): string
    {
        $op = $condition['op'] ?? '=';

        if (!is_string($op) || !in_array(strtolower(trim($op)), self::OPS, true)) {
            throw new Refusal('Onbekende vergelijking "' . (is_scalar($op) ? $op : '?') . '". Kies uit: ' . implode(' ', self::OPS) . '. '
                . 'Omkeren ("bevat niet", "niet in") doe je met "not": true bij de voorwaarde.');
        }

        return strtolower(trim($op));
    }

    /** @return array{0: string, 1: string} */
    private function splitRelationField(string $field): array
    {
        $parts = explode('.', $field);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new Refusal('Een veld via een relatie is relatie.kolom, één niveau diep, zoals customer.city.');
        }

        return [$parts[0], $parts[1]];
    }

    private function validateValue(Fields $fields, string $column, string $op, mixed $value): void
    {
        if (in_array($op, ['empty', 'filled'], true)) {
            return;
        }

        if ($op === 'placeholder') {
            if ($fields->type($column) !== 'text') {
                throw new Refusal('"placeholder" is voor tekst; "' . $column . '" is geen tekstveld.');
            }

            return;
        }

        if ($op === 'in') {
            if (!is_array($value) || !array_is_list($value) || $value === [] || count($value) > self::MAX_IN) {
                throw new Refusal('Bij "in" hoort een lijst van 1 tot ' . self::MAX_IN . ' waarden.');
            }

            foreach ($value as $entry) {
                $this->validateScalar($fields, $column, $op, $entry);
            }
        } else {
            $this->validateScalar($fields, $column, $op, $value);
        }

    }

    private function validateScalar(Fields $fields, string $column, string $op, mixed $value): void
    {
        if (!is_scalar($value)) {
            throw new Refusal('Geef bij "' . $column . '" één waarde, of gebruik "in" voor een lijst.');
        }

        $type = $fields->type($column);

        if ($op === 'like' && in_array($type, ['date', 'moment', 'number', 'boolean'], true)) {
            throw new Refusal('"like" is voor tekst; "' . $column . '" is geen tekstveld.');
        }

        if ($op === 'like' && self::likeTerm($value) === '') {
            throw new Refusal('Geef bij "like" het stukje tekst dat erin moet staan.');
        }

        if (in_array($type, ['date', 'moment'], true) && ToolCall::parseDate((string) $value) === null) {
            throw new Refusal('Geef "' . $column . '" als een echte datum in de vorm JJJJ-MM-DD.');
        }

        if ($type === 'moment' && $op === 'in') {
            throw new Refusal('"in" kan niet op een tijdstip ("' . $column . '"); gebruik >= en < met datums.');
        }

        if ($type === 'number' && (!is_numeric($value) || !is_finite((float) $value))) {
            throw new Refusal('"' . $column . '" is een getal; geef een getal.');
        }

        if ($type === 'boolean' && self::yesOrNo($value) === null) {
            throw new Refusal('"' . $column . '" is ja of nee; geef true of false.');
        }
    }

    private function compare(Builder $query, Fields $fields, string $column, string $op, mixed $value): void
    {
        $qualified = $query->qualifyColumn($column);
        $type = $fields->type($column);

        if ($op === 'empty' || $op === 'filled') {
            $empty = fn (Builder $q) => $type === 'text'
                ? $q->whereNull($qualified)->orWhere($qualified, '')
                : $q->whereNull($qualified);

            $op === 'empty'
                ? $query->where($empty)
                : $query->whereNot($empty);

            return;
        }

        /**
         * Filled in to get on with the job: empty, or one of the words people
         * type for "later" (Placeholder, the list find_placeholder_records
         * searches with). The model guessed those words itself, ten spellings at
         * a time, and still ran out of steps before it made the file.
         */
        if ($op === 'placeholder') {
            Placeholder::whereLooksLikeOne($query, $qualified);

            return;
        }

        /**
         * An empty column fails every comparison outright instead of making it
         * unknown. In SQL "NULL LIKE '%x%'" is neither true nor false, and "not"
         * of it is not true either, so a machine without a serial fell out of
         * "bevat onbekend" and out of "bevat niet onbekend" alike. "!=" already
         * counts an empty column as different.
         */
        if ($op !== '!=') {
            $query->whereNotNull($qualified);
        }

        if ($type === 'moment') {
            $this->compareMoment($query, $qualified, $op, ToolCall::parseDate((string) $value));

            return;
        }

        /**
         * Text is compared as text: MySQL compares a text column with a number
         * by turning every value into a number, and "abc" = 0 then matches.
         */
        $cast = fn ($entry) => match ($type) {
            'boolean' => self::yesOrNo($entry) ? 1 : 0,
            'number' => $entry + 0,
            default => is_bool($entry) ? (string) (int) $entry : (string) $entry,
        };

        match ($op) {
            'in' => $query->whereIn($qualified, array_map($cast, $value)),
            'like' => $query->where($qualified, 'like', SearchTerm::like(self::likeTerm($value))),
            '!=' => $query->where(fn (Builder $q) => $q->where($qualified, '!=', $cast($value))->orWhereNull($qualified)),
            default => $query->where($qualified, $op, $cast($value)),
        };
    }

    /**
     * A day compared with a stored moment, on the local clock: "before the 25th"
     * is before midnight here, not before midnight UTC, or two hours of the
     * evening before land on the wrong side.
     */
    private function compareMoment(Builder $query, string $qualified, string $op, \DateTimeInterface $day): void
    {
        $start = Clock::startOfLocalDay($day);
        $next = Clock::startOfLocalDay(CarbonImmutable::instance($day)->addDay());

        match ($op) {
            '=' => $query->where($qualified, '>=', $start)->where($qualified, '<', $next),
            '!=' => $query->where(fn (Builder $q) => $q->where($qualified, '<', $start)->orWhere($qualified, '>=', $next)->orWhereNull($qualified)),
            '<' => $query->where($qualified, '<', $start),
            '<=' => $query->where($qualified, '<', $next),
            '>' => $query->where($qualified, '>=', $next),
            '>=' => $query->where($qualified, '>=', $start),
        };
    }

    /**
     * Whether this person may see records of the related kind named by this
     * column: a column of its table goes through that kind's Fields like any
     * other read; a name made by an accessor (a contact's full name) has no
     * column of its own to refuse.
     */
    private function mayName(string $related, string $display): bool
    {
        if (!RecordKinds::mayRead($related, $this->user)) {
            return false;
        }

        $fields = new Fields($related, $this->user);

        return !isset($fields->columns()[$display]) || $fields->refusal($display) === null;
    }

    /**
     * What "like" looks for. It already means "contains", so the wildcards a
     * model adds out of habit are dropped: "%onbekend%" was searched for with
     * its percent signs as letters, and counted nothing where 142 machines were.
     */
    private static function likeTerm(mixed $value): string
    {
        return trim((string) $value, " \t%*");
    }

    /** True for a yes, false for a no, null for anything that is neither. */
    private static function yesOrNo(mixed $value): ?bool
    {
        $value = is_string($value) ? strtolower(trim($value)) : $value;

        return match (true) {
            in_array($value, self::YES, true) => true,
            in_array($value, self::NO, true) => false,
            default => null,
        };
    }

    private function checkSummable(string $field): void
    {
        $this->fields->check($field);

        if ($this->fields->type($field) !== 'number') {
            throw new Refusal('Optellen kan alleen met een getalveld; "' . $field . '" is dat niet.');
        }
    }

    /** One condition as the end of a sentence: "waarbij plaats is \"Tiel\"". */
    public function describeCondition(array $condition): string
    {
        return $this->describeOne($condition);
    }

    private function describeOne(array $condition): string
    {
        $condition = self::throughHas($condition);
        $not = self::yesOrNo($condition['not'] ?? false) === true;

        if (isset($condition['or']) && is_array($condition['or'])) {
            $either = '(' . implode(' of ', array_map(
                fn ($entry) => is_array($entry) && array_is_list($entry) ? $this->describeParts($entry) : $this->describeOne((array) $entry),
                $condition['or'],
            )) . ')';

            return $not ? 'behalve ' . $either : $either;
        }

        if (isset($condition['text'])) {
            return ($not ? 'zonder ' : 'met ') . '"' . implode(' ', self::wordsOf($condition['text'])) . '" in de tekst';
        }

        if (isset($condition['count'])) {
            $relation = Fields::relationOf($this->class, $condition['count']);
            $related = $relation?->getRelated()::class;
            $inner = $related === null ? '' : (new self($related, $this->user))->describeParts((array) ($condition['where'] ?? []));
            $words = match (strtolower(trim($condition['op'] ?? '='))) {
                '>' => 'meer dan',
                '>=' => 'minstens',
                '<' => 'minder dan',
                '<=' => 'hoogstens',
                '!=' => 'niet precies',
                default => 'precies',
            };

            return 'met ' . $words . ' ' . ($condition['value'] ?? 0) . ' ' . ($related === null ? $condition['count'] : RecordKinds::plural($related))
                . ($inner === '' ? '' : ' (' . $inner . ')');
        }

        if (isset($condition['has'])) {
            $relation = Fields::relationOf($this->class, $condition['has']);
            $related = $relation?->getRelated()::class;
            $noun = $related === null ? $condition['has'] : RecordKinds::noun($related);
            $inner = $related === null ? '' : (new self($related, $this->user))->describeParts((array) ($condition['where'] ?? []));

            return (self::yesOrNo($condition['not'] ?? false) ? 'zonder ' : 'met ') . $noun . ($inner === '' ? '' : ' (' . $inner . ')');
        }

        $field = $condition['field'];
        $fields = $this->fields;
        $naming = $this;
        $prefix = '';

        if (str_contains($field, '.')) {
            [$relation_name, $field] = explode('.', $field, 2);
            $relation = Fields::relationOf($this->class, $relation_name);

            if ($relation !== null) {
                $fields = new Fields($relation->getRelated()::class, $this->user);
                $naming = new self($relation->getRelated()::class, $this->user);
                $prefix = RecordKinds::noun($relation->getRelated()::class) . ' ';
            }
        }

        $asked = strtolower(trim($condition['op'] ?? '='));
        $op = $not ? match ($asked) {
            '=' => '!=',
            '!=' => '=',
            'empty' => 'filled',
            'filled' => 'empty',
            'placeholder' => 'real',
            default => $asked,
        } : $asked;
        $type = $fields->type($field);
        $label = $prefix . mb_strtolower($fields->label($field));

        $value = $condition['value'] ?? null;
        $value = $op === 'like' ? self::likeTerm($value) : $value;
        $values = is_array($value) ? $value : [$value];
        $names = $naming->namesFor($field, array_values(array_filter($values, fn ($entry) => is_int($entry) || (is_string($entry) && ctype_digit($entry)))));
        $shown = implode(', ', array_map(
            fn ($entry) => is_scalar($entry) && isset($names[$entry]) ? '"' . $names[$entry] . '"' : $this->shown($entry, $type),
            $values,
        ));

        $dated = in_array($type, ['date', 'moment'], true);

        $words = match ($op) {
            '=' => $dated ? 'op' : 'is',
            '!=' => $dated ? 'niet op' : 'is niet',
            '<' => $dated ? 'vóór' : 'kleiner dan',
            '>' => $dated ? 'na' : 'groter dan',
            '<=' => $dated ? 'op of vóór' : 'hoogstens',
            '>=' => $dated ? 'op of na' : 'minstens',
            'in' => 'is een van',
            'like' => 'bevat',
            'empty' => 'is leeg',
            'filled' => 'is ingevuld',
            'placeholder' => 'is leeg of "onbekend"',
            'real' => 'is echt ingevuld (niet leeg of "onbekend")',
            default => $op,
        };

        if ($not && $op === $asked) {
            $words = match ($op) {
                'like' => 'bevat niet',
                'in' => 'is geen van',
                default => 'niet ' . $words,
            };
        }

        return 'waarbij ' . $label . ' ' . $words . (in_array($op, ['empty', 'filled', 'placeholder', 'real'], true) ? '' : ' ' . $shown);
    }

    private function shown(mixed $value, string $type): string
    {
        if (in_array($type, ['date', 'moment'], true) && ($date = ToolCall::parseDate((string) $value)) !== null) {
            return $date->format('d-m-Y');
        }

        if ($type === 'boolean') {
            return self::yesOrNo($value) ? 'ja' : 'nee';
        }

        return '"' . (is_scalar($value) ? (string) $value : '') . '"';
    }
}
