<?php

namespace App\Domain\Assistant\Reading;

use App\Domain\Planning\Clock;
use App\Domain\Search\SearchTerm;
use App\Domain\Tools\ToolCall;
use App\Exceptions\Refusal;
use App\Models\User;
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
    public const OPS = ['=', '!=', '<', '>', '<=', '>=', 'in', 'like', 'empty', 'filled'];

    private const MAX_CONDITIONS = 10;

    private const MAX_IN = 200;

    private const MAX_GROUPS = 50;

    private const COUNT_OPS = ['=', '!=', '<', '>', '<=', '>='];

    /** How many records a measure is worked out for at most, to filter or add up. */
    private const MAX_MEASURED = 2000;

    /** How many relations deep "has" and "count" may reach: machine, werkbon, afspraak, uren. */
    private const MAX_DEPTH = 4;

    /** The ways a yes or a no may be written, for a ja/nee field and for "not". */
    private const YES = [true, 1, '1', 'true', 'ja'];

    private const NO = [false, 0, '0', 'false', 'nee'];

    private Fields $fields;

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
     * @return array{groups: array<int, array<string, mixed>>, more: bool}
     */
    public function group(Builder $query, string $field, ?string $sum = null): array
    {
        if ($sum !== null) {
            $this->checkSummable($sum);
        }

        if ($this->leadsThroughARelation($field)) {
            return $this->groupedThrough($query, $field, $sum);
        }

        self::checkGroupable($this->fields, $field);

        $rows = $sum !== null && $this->fields->isMeasure($sum)
            ? $this->measuredGroups($query, $field, $sum)
            : $this->countedGroups($query, $field, $sum);

        $more = $rows->count() > self::MAX_GROUPS;
        $rows = $rows->take(self::MAX_GROUPS);

        $names = $this->namesFor($field, $rows->pluck('value')->filter(fn ($value) => $value !== null)->all());

        $groups = $rows->map(function ($row) use ($field, $names, $sum) {
            $group = [$field => $row->value];

            if (isset($names[$row->value])) {
                $group['naam'] = $names[$row->value];
            }

            $group['aantal'] = (int) $row->aantal;

            if ($sum !== null) {
                $group['totaal_' . $sum] = $row->totaal === null ? 0 : $row->totaal + 0;
            }

            return $group;
        })->values()->all();

        return ['groups' => $groups, 'more' => $more];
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
        return Fields::relationOf($this->class, explode('.', $path)[0]) !== null;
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
     * @return array{groups: array<int, array<string, mixed>>, more: bool}
     */
    private function groupedThrough(Builder $query, string $path, ?string $sum): array
    {
        [$relations, $column] = $this->walk($path);
        $model = $query->getModel();
        $keys = $this->keysOfAtMostMeasured($query, 'Per "' . $path . '" tel');

        $visible = fn ($relation) => RecordKinds::constrain($relation->getQuery(), $this->user);
        $loads = [];

        foreach (array_keys($relations) as $step) {
            $loads[implode('.', array_slice($relations, 0, $step + 1))] = $visible;
        }

        $records = $model->newQuery()->whereKey($keys)->with($loads)->get();
        $values = match (true) {
            $sum === null => [],
            $this->fields->isMeasure($sum) => $this->fields->measure($sum)->of($records, $this->user),
            default => $records->mapWithKeys(fn (Model $record) => [$record->getKey() => $record->getAttribute($sum)])->all(),
        };
        $groups = [];

        foreach ($records as $record) {
            $reached = collect([$record]);

            foreach ($relations as $relation) {
                $reached = $reached->flatMap(fn (Model $from) => collect([$from->getRelation($relation)])->flatten()->filter());
            }

            $targets = $reached->mapWithKeys(fn (Model $target) => $column === null
                ? ['k' . $target->getKey() => [$target->getKey(), $target]]
                : [($value = $target->getRawOriginal($column)) === null ? '' : 'v' . $value => [$value, null]]);

            foreach ($targets->isEmpty() ? ['' => [null, null]] : $targets->all() as $group => [$value, $target]) {
                $groups[$group] ??= ['value' => $value, 'target' => $target, 'aantal' => 0, 'totaal' => 0.0];
                $groups[$group]['aantal']++;
                $groups[$group]['totaal'] += is_numeric($values[$record->getKey()] ?? null) ? $values[$record->getKey()] : 0;
            }
        }

        $sorted = collect($groups)->sortByDesc($sum === null ? 'aantal' : 'totaal')->values();

        return [
            'groups' => $sorted->take(self::MAX_GROUPS)->map(fn (array $group) => array_filter([
                $path => $group['value'],
                'naam' => $group['target'] === null ? ($group['value'] === null ? '(geen, of niet zichtbaar)' : null) : self::nameOf($group['target']),
                'aantal' => $group['aantal'],
                ...($sum === null ? [] : ['totaal_' . $sum => round($group['totaal'], 2)]),
            ], fn ($entry) => $entry !== null))->all(),
            'more' => $sorted->count() > self::MAX_GROUPS,
        ];
    }

    /**
     * A group path checked step by step: up to two relations, each to a kind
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
                self::checkGroupable($fields, $step);

                return [$relations, $step];
            }

            if (count($relations) === 2) {
                throw new Refusal('Groeperen gaat hoogstens twee relaties ver, zoals "serviceOrders.customer".');
            }

            $class = $fields->relation($step)->getRelated()::class;
            $relations[] = $step;
        }

        return [$relations, null];
    }

    /** How a record is called in a group: as its timeline calls it, else by its name, title or number. */
    private static function nameOf(Model $record): string
    {
        $label = method_exists($record, 'historyLabel') ? $record->historyLabel() : null;

        if (is_string($label) && trim($label) !== '') {
            return $label;
        }

        foreach (Fields::NAME_COLUMNS as $column) {
            $name = $record->getAttribute($column);

            if (is_scalar($name) && trim((string) $name) !== '') {
                return (string) $name;
            }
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
     * this person may see; the others stay a number.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int|string, string>
     */
    public function namesFor(string $field, array $ids): array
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

        return RecordKinds::query($related, $this->user)
            ->whereIn($relation->getRelated()->qualifyColumn($owner_key), $ids)
            ->get()
            ->mapWithKeys(fn (Model $model) => [$model->getAttribute($owner_key) => (string) $model->getAttribute($display)])
            ->all();
    }

    /**
     * The names behind the foreign keys of one record, as column => name, with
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

            $found = RecordKinds::query($related, $this->user)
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

        $unknown = array_diff(array_keys($condition), ['field', 'op', 'value', 'has', 'not', 'count', 'where', 'or']);

        if ($unknown !== []) {
            throw new Refusal('Onbekend in een voorwaarde: ' . implode(', ', $unknown) . '. Gebruik field, op en value, has en not, '
                . 'count met where, op en value, of or met een lijst voorwaarden.');
        }

        if (isset($condition['count'])) {
            $this->applyCount($query, $condition);

            return;
        }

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

        $this->fields->check($condition['field']);
        $this->validateValue($this->fields, $condition['field'], $op, $value);
        $this->compare($query, $this->fields, $condition['field'], $op, $value);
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
            RecordKinds::constrain($counted, $this->user);
            $related->apply($counted, $inner);
        }, $op, $value);
    }

    /**
     * Has one (or, with not, none) of the related records, those meeting their
     * own conditions when given: a werkbon whose customer has no contract, an
     * hour registration on an appointment of a werkbon with a certain machine.
     * Each step is read through its own kind's visibility, as a count is.
     */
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
            RecordKinds::constrain($inner_query, $this->user);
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

        if ($op === 'in') {
            if (!is_array($value) || !array_is_list($value) || $value === [] || count($value) > self::MAX_IN) {
                throw new Refusal('Bij "in" hoort een lijst van 1 tot ' . self::MAX_IN . ' waarden.');
            }

            foreach ($value as $entry) {
                $this->validateScalar($fields, $column, $op, $entry);
            }

            return;
        }

        $this->validateScalar($fields, $column, $op, $value);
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

    private function describeOne(array $condition): string
    {
        $not = self::yesOrNo($condition['not'] ?? false) === true;

        if (isset($condition['or']) && is_array($condition['or'])) {
            $either = '(' . implode(' of ', array_map(
                fn ($entry) => is_array($entry) && array_is_list($entry) ? $this->describeParts($entry) : $this->describeOne((array) $entry),
                $condition['or'],
            )) . ')';

            return $not ? 'behalve ' . $either : $either;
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
            default => $op,
        };

        if ($not && $op === $asked) {
            $words = match ($op) {
                'like' => 'bevat niet',
                'in' => 'is geen van',
                default => 'niet ' . $words,
            };
        }

        return 'waarbij ' . $label . ' ' . $words . (in_array($op, ['empty', 'filled'], true) ? '' : ' ' . $shown);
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
