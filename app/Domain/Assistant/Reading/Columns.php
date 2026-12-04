<?php

namespace App\Domain\Assistant\Reading;

use App\Domain\Planning\Clock;
use App\Exceptions\Refusal;
use App\Models\User;
use App\Support\Spreadsheets\SheetWriter;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use UnitEnum;

/**
 * The columns of a list of records of one kind, as one person may read them:
 * what the assistant's spreadsheets are made of.
 *
 * A column is one of:
 *
 * - a field of the kind ("order_date"); a foreign key comes back as the name of
 *   the record it points at, through `$activity_relations`, as everywhere else;
 * - a field of a related record, one level deep ("customer.city"); a relation to
 *   many gives every value in one cell;
 * - a relation to many on its own ("events"): how many there are.
 *
 * Every field goes through Fields, every relation through Fields::relation, and
 * related records are loaded through their own kind's visibility, so a column
 * holds exactly what read_records would let this person read and nothing more.
 * A refusal says which fields and relations there are, so the model can pick
 * again rather than guess.
 */
final class Columns
{
    public const MAX = 30;

    private const MAX_VALUES_PER_CELL = 50;

    /** Excel holds 32,767 characters in a cell and refuses the file beyond it. */
    private const LONGEST_CELL = 32000;

    /** A text in the preview the model reads: enough to see the column is right. */
    private const LONGEST_IN_PREVIEW = 300;

    /** Columns every table has and no timeline names. */
    private const COMMON_LABELS = ['created_at' => 'Aangemaakt op', 'updated_at' => 'Gewijzigd op'];

    /**
     * @var array<int, array{field: string, label: string, class: class-string<Model>, column: string, relation: ?string,
     *     many: bool, count: bool, type: string, euros: bool, named: bool, measure: bool}>
     */
    private array $columns = [];

    private Fields $fields;

    /** @var array<string, string> */
    private array $labels;

    /**
     * @param  class-string<Model>  $class
     * @param  array<string, string>  $labels  field => header, for the columns that should not take the field's own name
     */
    public function __construct(public readonly string $class, private readonly User $user, mixed $fields, mixed $labels = [])
    {
        $this->fields = new Fields($class, $user);

        if (!is_array($fields) || !array_is_list($fields) || $fields === []) {
            throw new Refusal('Geef de kolommen als lijst van velden, zoals ["id", "order_date", "customer.name"]. ' . $this->menu());
        }

        if (count($fields) > self::MAX) {
            throw new Refusal('Hoogstens ' . self::MAX . ' kolommen.');
        }

        $labels = $this->labels = is_array($labels) ? array_filter($labels, 'is_string') : [];

        foreach ($fields as $field) {
            if (!is_string($field) || trim($field) === '') {
                throw new Refusal('Een kolom is een veldnaam, zoals "order_date" of "customer.name".');
            }

            $label = $labels[trim($field)] ?? null;

            /** A header that is a number becomes a list position in the sheet's own bookkeeping, and the column empty. */
            if (is_string($label) && is_numeric(trim($label))) {
                throw new Refusal('Een kopje is tekst, geen getal ("' . trim($label) . '"): maak er bijvoorbeeld "Jaar ' . trim($label) . '" van.');
            }

            $this->columns[] = $this->resolve(trim($field), is_string($label) && trim($label) !== '' ? trim($label) : null);
        }

        $this->makeLabelsUnique();
    }

    /**
     * The columns as they are kept, with the header each one got: opened again
     * later, the file has the headers the model was shown.
     *
     * @return array<int, array{field: string, label: string}>
     */
    public function specs(): array
    {
        return array_map(fn (array $column) => ['field' => $column['field'], 'label' => $column['label']], $this->columns);
    }

    /**
     * Columns to offer beside the chosen ones, not ticked: the number, the fields
     * the timeline names, and whatever the model thought worth offering (the
     * monteurs on a werkbon are a relation, not a field). A field this person may
     * not read is not offered; one the model made up is refused like a column.
     *
     * @param  array<int, mixed>  $extra
     * @return array<int, array{field: string, label: string}>
     */
    public function options(array $extra = []): array
    {
        $chosen = array_column($this->columns, 'field');
        $taken = array_map('mb_strtolower', $this->labels());
        $extra = array_values(array_filter($extra, 'is_string'));
        $offers = [];

        foreach (array_unique([...$extra, (new $this->class)->getKeyName(), ...$this->fields->labelled()]) as $field) {
            if (in_array($field, $chosen, true)) {
                continue;
            }

            try {
                $column = $this->resolve($field, $this->labels[$field] ?? null);
            } catch (Refusal $refusal) {
                if (in_array($field, $extra, true)) {
                    throw $refusal;
                }

                continue;
            }

            /** A header that is already on the sheet is, near enough always, the same thing reached another way. */
            if (in_array(mb_strtolower($column['label']), $taken, true)) {
                continue;
            }

            $taken[] = mb_strtolower($column['label']);
            $offers[] = ['field' => $field, 'label' => $column['label']];
        }

        return $offers;
    }

    /** @return array<int, string> */
    public function labels(): array
    {
        return array_column($this->columns, 'label');
    }

    /**
     * The headers with the number format each column needs, as SheetWriter takes them.
     *
     * @return array<string, string|null>
     */
    public function headers(): array
    {
        $headers = [];

        foreach ($this->columns as $column) {
            $headers[$column['label']] = $this->format($column);
        }

        return $headers;
    }

    /**
     * Orders by one field of the kind, or of the one record it belongs to
     * (customer.name: by customer, alphabetically), then by the key, so the same
     * question gives the same file. Without a field: by the key.
     */
    public function sort(Builder $query, ?string $field, bool $descending): Builder
    {
        $key = $query->getModel()->getKeyName();
        $query->reorder();

        if (filled($field) && str_contains($field, '.')) {
            $this->sortThrough($query, $field, $descending);
        } elseif (filled($field) && $field !== $key) {
            if ($this->fields->isMeasure($field)) {
                throw new Refusal('Sorteren op een berekend veld ("' . $field . '") kan niet; dat kan in Excel zelf.');
            }

            if (!isset($this->fields->columns()[$field])) {
                throw new Refusal('Sorteren kan op een veld van een ' . RecordKinds::noun($this->class) . ' zelf. '
                    . ($this->fields->refusal($field) ?? ''));
            }

            $this->fields->check($field);
            $query->orderBy($query->qualifyColumn($field), $descending ? 'desc' : 'asc');
        }

        return $query->orderBy($query->qualifyColumn($key), $descending ? 'desc' : 'asc');
    }

    /**
     * By a field of the record each row belongs to, read through that kind's own
     * visibility: a customer this person may not see sorts as having no name,
     * rather than putting its machines in the order of a name they cannot read.
     */
    private function sortThrough(Builder $query, string $field, bool $descending): void
    {
        [$relation_name, $column] = array_pad(explode('.', $field, 2), 2, '');
        $relation = $this->fields->relation($relation_name);

        if (!$relation instanceof BelongsTo || $column === '' || str_contains($column, '.')) {
            throw new Refusal('Sorteren via een relatie kan alleen op het ene record waar een ' . RecordKinds::noun($this->class)
                . ' bij hoort, één niveau diep, zoals customer.name.');
        }

        $related = new Fields($relation->getRelated()::class, $this->user);

        if ($related->isMeasure($column) || !isset($related->columns()[$column])) {
            throw new Refusal('Sorteren kan op een gewoon veld van ' . RecordKinds::noun($relation->getRelated()::class) . '. '
                . ($related->refusal($column) ?? ''));
        }

        $related->check($column);
        $owner = $relation->getRelated();

        $query->orderBy(
            RecordKinds::constrain($owner->newQuery(), $this->user)
                ->select($owner->qualifyColumn($column))
                ->whereColumn($owner->qualifyColumn($relation->getOwnerKeyName()), $query->qualifyColumn($relation->getForeignKeyName()))
                ->limit(1),
            $descending ? 'desc' : 'asc',
        );
    }

    /**
     * One row per record, as header => value: dates and moments as dates, numbers
     * as numbers, a yes/no as a yes/no, and everything else as text.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(Builder $query, int $limit): array
    {
        return $this->rowsOf((clone $query)->limit($limit)->get());
    }

    /**
     * The rows of records somebody already has, in their order: the details
     * under each row of a sheet, loaded through the relation.
     *
     * @param  EloquentCollection<int, Model>  $records
     * @return array<int, array<string, mixed>>
     */
    public function rowsOf(EloquentCollection $records): array
    {
        if ($records->isEmpty()) {
            return [];
        }

        $strict = [];
        $limited = [];
        $counts = [];

        foreach ($this->columns as $index => $column) {
            if ($column['count']) {
                $counts[$column['relation'] . ' as ' . $this->countAlias($index)] = fn (Builder $inner) => RecordKinds::constrain($inner, $this->user);
            } elseif ($column['relation'] !== null) {
                /**
                 * The name of the one record a visible record points at, as its
                 * screen shows it: a monteur's werkbon with its klant. Any other
                 * field, and every list, through the kind's own visibility.
                 */
                $named = !$column['many'] && (($column['record'] ?? false) || in_array($column['column'], Fields::NAME_COLUMNS, true));
                $steps = explode('.', $column['relation']);

                foreach (array_keys($steps) as $step) {
                    $path = implode('.', array_slice($steps, 0, $step + 1));
                    $strict[$path] = ($strict[$path] ?? false) || !$named;
                }

                /** A list is capped per record, on the relation: a cap on the query underneath would count every record's together. */
                if ($column['many']) {
                    $limited[$column['relation']] = true;
                }
            }
        }

        $loads = [];

        foreach ($strict as $path => $constrained) {
            $loads[$path] = function (Relation $relation) use ($constrained, $limited, $path) {
                if ($constrained) {
                    RecordKinds::constrain($relation->getQuery(), $this->user);
                }

                if (isset($limited[$path])) {
                    $relation->limit(self::MAX_VALUES_PER_CELL + 1);
                }
            };
        }

        $records->load($loads);

        if ($counts !== []) {
            $records->loadCount($counts);
        }

        $names = $this->names($records->all());
        $measured = [];

        foreach ($this->columns as $index => $column) {
            if ($column['measure']) {
                $measured[$index] = $this->fields->isState($column['field'])
                    ? $this->fields->state($column['field'])->of($records)
                    : $this->fields->measure($column['field'])->of($records, $this->user);
            }
        }

        return $records->map(function (Model $record) use ($names, $measured) {
            $row = [];

            foreach ($this->columns as $index => $column) {
                $row[$column['label']] = $column['measure']
                    ? $measured[$index][$record->getKey()] ?? null
                    : $this->value($record, $index, $column, $names[$index] ?? []);
            }

            return $row;
        })->all();
    }

    /**
     * The same rows as a person would read them off the sheet, long texts cut
     * short: for the model to check it picked the right columns.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function asShown(array $rows): array
    {
        return array_map(function (array $row) {
            $shown = [];

            foreach ($this->columns as $column) {
                $value = $this->asText($row[$column['label']] ?? null, $column);
                $shown[$column['label']] = is_string($value) && mb_strlen($value) > self::LONGEST_IN_PREVIEW
                    ? mb_substr($value, 0, self::LONGEST_IN_PREVIEW) . '…'
                    : $value;
            }

            return $shown;
        }, $rows);
    }

    /** @return array{field: string, label: string, class: class-string<Model>, column: string, relation: ?string, many: bool, count: bool, type: string, euros: bool, named: bool, measure: bool} */
    private function resolve(string $field, ?string $label): array
    {
        if (str_contains($field, '.')) {
            return $this->related($field, $label);
        }

        if ($this->fields->isMeasure($field) || $this->fields->isState($field)) {
            $this->fields->check($field);

            return [...$this->column($field, $label ?? $this->fields->label($field), $this->class, $field, $this->fields), 'measure' => true];
        }

        if (isset($this->fields->columns()[$field])) {
            $this->fields->check($field);

            return $this->column($field, $label ?? $this->labelOf($this->fields, $field), $this->class, $field, $this->fields);
        }

        if (Fields::relationOf($this->class, $field) !== null) {
            $relation = $this->fields->relation($field);
            $related = $relation->getRelated()::class;

            /** The record by the name it goes by everywhere: "asset" is "Daikin RXM25R (serienummer J3309414)". */
            if (Fields::isToOne($relation)) {
                return [
                    'field' => $field,
                    'label' => $label ?? ucfirst(RecordKinds::noun($related)),
                    'class' => $related,
                    'column' => $relation->getRelated()->getKeyName(),
                    'relation' => $field,
                    'many' => false,
                    'count' => false,
                    'type' => 'string',
                    'euros' => false,
                    'named' => false,
                    'measure' => false,
                    'record' => true,
                ];
            }

            return [
                'field' => $field,
                'label' => $label ?? 'Aantal ' . RecordKinds::plural($related),
                'class' => $related,
                'column' => $relation->getRelated()->getKeyName(),
                'relation' => $field,
                'many' => true,
                'count' => true,
                'type' => 'number',
                'euros' => false,
                'named' => false,
                'measure' => false,
            ];
        }

        throw new Refusal(($this->fields->refusal($field) ?? 'Onbekend veld "' . $field . '".') . ' ' . $this->relationsLine());
    }

    /** @return array{field: string, label: string, class: class-string<Model>, column: string, relation: ?string, many: bool, count: bool, type: string, euros: bool, named: bool, measure: bool} */
    private function related(string $field, ?string $label): array
    {
        $parts = explode('.', $field);

        if (count($parts) === 3 && ($named = $this->namedThrough(...$parts)) !== null) {
            return [...$this->related($named, $label), 'field' => $field];
        }

        if (count($parts) > 2 && count($parts) <= 4 && ($chain = $this->toOneChain(array_slice($parts, 0, -1))) !== null) {
            return $this->throughChain($field, $label, $chain, end($parts));
        }

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new Refusal('Een kolom via een relatie is relatie.kolom, zoals customer.city, of tot drie relaties diep '
                . 'zolang elke stap één record geeft (asset.product.brand.name). Via een relatie met meer records: maak het '
                . 'blad van de soort die er dichterbij zit, of zet die records met details eronder.');
        }

        [$relation_name, $column] = $parts;
        $relation = $this->fields->relation($relation_name);
        $related = $relation->getRelated()::class;
        $related_fields = new Fields($related, $this->user);
        $related_fields->check($column);

        if ($related_fields->isMeasure($column)) {
            throw new Refusal('Een berekend veld ("' . $column . '") gaat alleen over de soort zelf, niet via een relatie.');
        }

        $many = !Fields::isToOne($relation);

        /** A record's own name is the record: "Fase", "Medewerkers", not "Fase naam". */
        $label ??= in_array($column, Fields::NAME_COLUMNS, true)
            ? ucfirst($many ? RecordKinds::plural($related) : RecordKinds::noun($related))
            : ucfirst(RecordKinds::noun($related)) . ' ' . mb_strtolower($this->labelOf($related_fields, $column));

        return $this->column($field, $label, $related, $column, $related_fields, $relation_name, $many);
    }

    /**
     * Relations that each give one record, up to three, to a kind this person
     * may read at every step: a keuring's machine's product's merk. Null when
     * a step gives more than one.
     *
     * @param  array<int, string>  $relations
     * @return array{0: class-string<Model>, 1: string}|null
     */
    private function toOneChain(array $relations): ?array
    {
        $class = $this->class;

        foreach ($relations as $name) {
            $relation = (new Fields($class, $this->user))->relation($name);

            if (!Fields::isToOne($relation)) {
                return null;
            }

            $class = $relation->getRelated()::class;
        }

        return [$class, implode('.', $relations)];
    }

    /**
     * A field at the end of a chain of single records, read record by record
     * through each one's own visibility.
     *
     * @param  array{0: class-string<Model>, 1: string}  $chain
     */
    private function throughChain(string $field, ?string $label, array $chain, string $column): array
    {
        [$related, $path] = $chain;
        $related_fields = new Fields($related, $this->user);
        $related_fields->check($column);

        if ($related_fields->isMeasure($column)) {
            throw new Refusal('Een berekend veld ("' . $column . '") gaat alleen over de soort zelf, niet via een relatie.');
        }

        $label ??= in_array($column, Fields::NAME_COLUMNS, true)
            ? ucfirst(RecordKinds::noun($related))
            : ucfirst(RecordKinds::noun($related)) . ' ' . mb_strtolower($this->labelOf($related_fields, $column));

        return $this->column($field, $label, $related, $column, $related_fields, $path);
    }

    /** @return array{field: string, label: string, class: class-string<Model>, column: string, relation: ?string, many: bool, count: bool, type: string, euros: bool, named: bool, measure: bool} */
    private function column(string $field, string $label, string $class, string $column, Fields $fields, ?string $relation = null, bool $many = false): array
    {
        $this->refuseHiddenNames($field, $column, $fields);

        return [
            'field' => $field,
            'label' => $label,
            'class' => $class,
            'column' => $column,
            'relation' => $relation,
            'many' => $many,
            'count' => false,
            'type' => $fields->type($column),
            'euros' => !$fields->isMeasure($column) && !$fields->isState($column) && $fields->isEuros($column),
            'named' => !$fields->isMeasure($column) && !$fields->isState($column) && $fields->nameSource($column) !== null,
            'measure' => false,
        ];
    }

    /**
     * A column that points at a record is written as that record's name; where
     * the name is hidden from this person the cell held the bare id, a list
     * of "6, 13, 17" under the header Merk. The column is refused instead.
     */
    private function refuseHiddenNames(string $field, string $column, Fields $fields): void
    {
        if ($fields->isMeasure($column) || $fields->isState($column) || ($source = $fields->nameSource($column)) === null) {
            return;
        }

        $relation = Fields::relationOf($fields->class, $source[0]);
        $related = $relation === null ? null : $relation->getRelated()::class;

        $related_fields = $related === null ? null : new Fields($related, $this->user);

        /** A product is named by a label, not by a column called name: nothing to refuse there. */
        if ($related !== null && RecordKinds::mayRead($related, $this->user)
            && (!isset($related_fields->columns()[$source[1]]) || $related_fields->refusal($source[1]) === null)) {
            return;
        }

        throw new Refusal('"' . $field . '" wijst naar een ' . RecordKinds::noun($related ?? $fields->class)
            . ' waarvan deze gebruiker de naam niet mag zien. Laat de kolom weg en zeg dat in één zin.');
    }

    private function labelOf(Fields $fields, string $column): string
    {
        if ($column === (new ($fields->class))->getKeyName()) {
            return 'Nummer';
        }

        return ucfirst($fields->label($column) === str_replace('_', ' ', $column) && isset(self::COMMON_LABELS[$column])
            ? self::COMMON_LABELS[$column]
            : $fields->label($column));
    }

    /**
     * "product.brand.name" as the column that already shows that name,
     * "product.brand_id": a reference column of the related record is written
     * as the name of what it points at. Null when there is no such column.
     */
    private function namedThrough(string $relation_name, string $further, string $column): ?string
    {
        $relation = Fields::relationOf($this->fields->class, $relation_name);

        if ($relation === null) {
            return null;
        }

        foreach ((new Fields($relation->getRelated()::class, $this->user))->nameSources() as $key => [$source, $display]) {
            if ($source === $further && $display === $column) {
                return $relation_name . '.' . $key;
            }
        }

        return null;
    }

    /** Two columns under one header would land in one cell of the row. */
    private function makeLabelsUnique(): void
    {
        $seen = [];

        foreach ($this->columns as $index => $column) {
            $label = $column['label'];
            $number = 1;

            while (isset($seen[mb_strtolower($label)])) {
                $label = $column['label'] . ' (' . ++$number . ')';
            }

            $seen[mb_strtolower($label)] = true;
            $this->columns[$index]['label'] = $label;
        }
    }

    /** @param  array{type: string, euros: bool, named: bool, many: bool, count: bool}  $column */
    private function format(array $column): ?string
    {
        if ($column['count'] || $column['many'] || $column['named']) {
            return null;
        }

        return match (true) {
            $column['euros'] => SheetWriter::EURO,
            $column['type'] === 'date' => SheetWriter::DUTCH_DATE,
            $column['type'] === 'moment' => SheetWriter::DUTCH_DATETIME,
            default => null,
        };
    }

    private function countAlias(int $index): string
    {
        return 'assistant_column_' . $index . '_count';
    }

    /**
     * The names behind every foreign key in the columns, per column, in one query
     * per column rather than one per row; only of records this person may see.
     *
     * @param  array<int, Model>  $records
     * @return array<int, array<int|string, string>>
     */
    private function names(array $records): array
    {
        $names = [];

        foreach ($this->columns as $index => $column) {
            if (!$column['named']) {
                continue;
            }

            $ids = [];

            foreach ($records as $record) {
                foreach ($this->sources($record, $column) as $source) {
                    $value = $source->getRawOriginal($column['column']);

                    if (is_int($value) || (is_string($value) && $value !== '')) {
                        $ids[$value] = $value;
                    }
                }
            }

            $names[$index] = $ids === [] ? [] : (new Conditions($column['class'], $this->user))->namesFor($column['column'], array_values($ids), pointed_at: true);
        }

        return $names;
    }

    /**
     * The records a column reads from: the record itself, the one it points at,
     * or every one of its related records.
     *
     * @return array<int, Model>
     */
    private function sources(Model $record, array $column): array
    {
        if ($column['relation'] === null) {
            return [$record];
        }

        $related = $record;

        foreach (explode('.', $column['relation']) as $step) {
            $related = $related instanceof Model ? $related->getRelation($step) : null;
        }

        if ($related === null) {
            return [];
        }

        return $related instanceof Model ? [$related] : $related->all();
    }

    /** @param  array<int|string, string>  $names */
    private function value(Model $record, int $index, array $column, array $names): mixed
    {
        if ($column['count']) {
            return (int) $record->getAttribute($this->countAlias($index));
        }

        $values = array_map(fn (Model $source) => $this->cell($source, $column, $names), $this->sources($record, $column));

        if (!$column['many']) {
            return $values[0] ?? null;
        }

        $texts = array_values(array_filter(
            array_map(fn ($value) => $this->asText($value, $column), $values),
            fn ($text) => $text !== null && $text !== '',
        ));

        /** The same name twice is one record named twice; the same number twice is two of them. */
        if ($column['named'] || in_array($column['column'], Fields::NAME_COLUMNS, true)) {
            $texts = array_values(array_unique($texts));
        }

        $shown = implode(', ', array_slice($texts, 0, self::MAX_VALUES_PER_CELL));

        return count($texts) > self::MAX_VALUES_PER_CELL ? $shown . ', …' : $shown;
    }

    /** @param  array<int|string, string>  $names */
    private function cell(Model $source, array $column, array $names): mixed
    {
        if ($column['record'] ?? false) {
            return Conditions::nameOf($source);
        }

        $raw = $source->getRawOriginal($column['column']);

        if ($raw === null) {
            return null;
        }

        /** A record the person may not see stays empty: its id under "Klant" said there was one, and which. */
        if ($column['named']) {
            return $names[$raw] ?? null;
        }

        return match ($column['type']) {
            'date' => CarbonImmutable::parse($raw, 'UTC')->startOfDay(),
            'moment' => CarbonImmutable::parse($raw, 'UTC'),
            'number' => is_numeric($raw) ? $raw + 0 : $raw,
            'boolean' => (bool) $raw,
            default => $this->text($source->getAttribute($column['column'])),
        };
    }

    private function text(mixed $value): ?string
    {
        $value = match (true) {
            $value === null => null,
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            is_array($value), $value instanceof \JsonSerializable => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            is_object($value) && !method_exists($value, '__toString') => null,
            default => $value,
        };

        $value = Fields::withoutFileData($value);

        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        return mb_strlen($value) > self::LONGEST_CELL ? mb_substr($value, 0, self::LONGEST_CELL) . '…' : $value;
    }

    /** A value as it reads on the sheet: a date as a Dutch date, a moment on the local clock. */
    private function asText(mixed $value, array $column): mixed
    {
        return match (true) {
            $value instanceof CarbonInterface => $column['type'] === 'date'
                ? $value->format('d-m-Y')
                : Clock::toLocal($value)->format('d-m-Y H:i'),
            is_bool($value) => $value ? 'ja' : 'nee',
            default => $value,
        };
    }

    private function menu(): string
    {
        return 'Velden: ' . implode(', ', $this->fields->readable()) . '. ' . $this->relationsLine();
    }

    private function relationsLine(): string
    {
        $names = $this->fields->relationNames();

        return $names === [] ? '' : 'Relaties (als relatie.veld, of alleen de naam voor het aantal): ' . implode(', ', $names) . '.';
    }
}
