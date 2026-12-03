<?php

namespace App\Domain\Assistant\Reading;

use App\Exceptions\Refusal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * The records under each row of a worksheet: the monteurs and their hours under
 * every werkbon, the werkbonnen under every klant, the tasks under every werkbon.
 * One relation of the sheet's kind to many records, with columns, conditions and
 * an order of its own, read through the related kind's visibility like every
 * other column.
 *
 * Kept with the sheet and made again when the file is downloaded, like the
 * sheet's own columns.
 */
final class SheetDetails
{
    /** The most details under one row; a row with more lists these and says so. */
    public const MAX_PER_RECORD = 200;

    private const KEYS = ['relation', 'where', 'columns', 'labels', 'offer', 'sort', 'descending', 'keep_empty'];

    /** @var class-string<Model> */
    public readonly string $class;

    public readonly Conditions $conditions;

    public readonly Columns $columns;

    /** @var array<int, string> what Conditions::resolve() read differently in where */
    public array $read_as = [];

    /**
     * @param  class-string<Model>  $parent
     * @param  array<int, mixed>  $where
     * @param  array<string, string>  $labels
     */
    private function __construct(
        string $parent,
        User $user,
        public readonly string $relation,
        public readonly array $where,
        mixed $fields,
        private readonly array $labels,
        public readonly ?string $sort,
        public readonly bool $descending,
    ) {
        $related = (new Fields($parent, $user))->relation($relation);

        if (Fields::isToOne($related)) {
            throw new Refusal('Onder elke ' . RecordKinds::noun($parent) . ' komen records waarvan er meer kunnen zijn. "'
                . $relation . '" is er één: zet een veld ervan als kolom, zoals ' . $relation . '.name.');
        }

        $this->class = $related->getRelated()::class;
        $this->conditions = new Conditions($this->class, $user);
        $this->columns = new Columns($this->class, $user, $fields, $labels);

        if ($this->conditions->measuresAny($where)) {
            throw new Refusal('"where" bij details is een lijst met voorwaarden, zonder berekende velden.');
        }

        /** Checked now, so a wrong field is refused while the model can still pick again, not when somebody downloads. */
        $this->columns->sort($this->conditions->query($where), $sort, $descending);
    }

    /** What the model asked for under each row; a Refusal says what is wrong with it. */
    public static function fromInput(string $parent, User $user, mixed $input): self
    {
        /** A list of one can only mean that one; the models write it often enough to save them the round. */
        if (is_array($input) && array_is_list($input) && count($input) === 1) {
            $input = $input[0];
        }

        if (!is_array($input) || array_is_list($input)) {
            throw new Refusal('details is één object, één relatie per blad: {"relation": "assignments", "columns": '
                . '["user_id", "planned_hours"]}, met eventueel where, labels, offer, sort en descending.');
        }

        $unknown = array_diff(array_keys($input), self::KEYS);

        if ($unknown !== []) {
            throw new Refusal('Onbekend in details: ' . implode(', ', $unknown) . '. details kent: ' . implode(', ', self::KEYS) . '.');
        }

        foreach (['where' => 'een lijst', 'columns' => 'een lijst', 'offer' => 'een lijst', 'labels' => 'een object'] as $key => $shape) {
            if (array_key_exists($key, $input) && $input[$key] !== null && !is_array($input[$key])) {
                throw new Refusal('"details.' . $key . '" is ' . $shape . ', geen tekst.');
            }
        }

        $text = fn (string $key) => is_string($input[$key] ?? null) && trim($input[$key]) !== '' ? trim($input[$key]) : null;

        if ($text('relation') === null) {
            throw new Refusal('Geef in details de relation: welke records er onder elke ' . RecordKinds::noun($parent) . ' komen. '
                . 'Relaties: ' . implode(', ', (new Fields($parent, $user))->relationNames()) . '.');
        }

        $where = $input['where'] ?? [];
        $resolver = null;

        if ($where !== []) {
            $resolver = new Conditions((new Fields($parent, $user))->relation($text('relation'))->getRelated()::class, $user);
            $where = $resolver->resolve($where);
        }

        $details = new self(
            $parent,
            $user,
            $text('relation'),
            $where,
            $input['columns'] ?? [],
            $input['labels'] ?? [],
            $text('sort'),
            filter_var($input['descending'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
        $details->read_as = $resolver?->readAs() ?? [];

        return $details;
    }

    /**
     * As it was kept, with the columns somebody ticked on the card instead.
     *
     * @param  class-string<Model>  $parent
     * @param  array<string, mixed>  $stored
     * @param  array<int, mixed>|null  $fields
     */
    public static function fromStored(string $parent, User $user, array $stored, ?array $fields = null): self
    {
        return new self(
            $parent,
            $user,
            $stored['relation'],
            $stored['where'] ?? [],
            $fields ?? array_column($stored['columns'] ?? [], 'field'),
            [...($stored['labels'] ?? []), ...array_column($stored['columns'] ?? [], 'label', 'field')],
            $stored['sort'] ?? null,
            (bool) ($stored['descending'] ?? false),
        );
    }

    /** @return array<string, mixed> */
    public function toStored(): array
    {
        return [
            'relation' => $this->relation,
            'where' => $this->where,
            'columns' => $this->columns->specs(),
            'labels' => $this->labels,
            'sort' => $this->sort,
            'descending' => $this->descending,
        ];
    }

    /** "Inzetten", "Werkbonnen waarbij ...": what is under each row. */
    public function name(): string
    {
        return $this->conditions->describe($this->where);
    }

    /**
     * Per record, the rows under it and the note in their place or after them.
     *
     * @param  EloquentCollection<int, Model>  $records
     * @return array<int, array{rows: array<int, array<string, mixed>>, note: ?string}>
     */
    public function under(EloquentCollection $records): array
    {
        $records->load([$this->relation => function (Relation $relation) {
            $this->narrow($relation->getQuery());

            if ($this->sort === null) {
                $relation->orderBy($relation->getRelated()->getQualifiedKeyName());
            } else {
                $this->columns->sort($relation->getQuery(), $this->sort, $this->descending);
            }

            $relation->limit(self::MAX_PER_RECORD + 1);
        }]);

        $lists = $records->map(fn (Model $record) => $record->getRelation($this->relation));
        $listed = $lists->flatMap(fn (EloquentCollection $list) => $list->take(self::MAX_PER_RECORD)->all());
        $rows = $this->columns->rowsOf(new EloquentCollection($listed->all()));
        $under = [];
        $at = 0;

        foreach ($lists as $list) {
            $taken = min($list->count(), self::MAX_PER_RECORD);
            $under[] = ['rows' => array_slice($rows, $at, $taken), 'note' => $this->note($list->count())];
            $at += $taken;
        }

        return $under;
    }

    /**
     * How many details each record of this query has, as under() reads them;
     * the first $limit records.
     *
     * @return Collection<int, int>
     */
    public function countsUnder(Builder $records, int $limit): Collection
    {
        return (clone $records)
            ->select($records->getModel()->getQualifiedKeyName())
            ->withCount([$this->relation . ' as assistant_details_count' => fn (Builder $details) => $this->narrow($details)])
            ->limit($limit)
            ->pluck('assistant_details_count');
    }

    /** What a record with this many details says under them: that it has none, or that not all of them are there. */
    public function note(int $count): ?string
    {
        return match (true) {
            $count === 0 => 'Geen ' . RecordKinds::plural($this->class),
            $count > self::MAX_PER_RECORD => 'Alleen de eerste ' . self::MAX_PER_RECORD . ' staan hier.',
            default => null,
        };
    }

    /**
     * Only the details this person may see and that meet the conditions: a
     * subquery of their own kind carries its visibility, so the relation cannot
     * reach past what read_records would.
     */
    private function narrow(Builder $details): Builder
    {
        $key = $details->getModel()->getQualifiedKeyName();

        return $details->whereIn($key, $this->conditions->query($this->where)->select($key));
    }
}
