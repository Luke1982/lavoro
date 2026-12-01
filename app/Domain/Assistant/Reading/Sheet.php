<?php

namespace App\Domain\Assistant\Reading;

use App\Exceptions\Refusal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One worksheet of an assistant spreadsheet, as one person may read it: the
 * records of one kind that meet the conditions, in the chosen columns, sorted,
 * and on request split into a tab per value of one field ("per fase", "per
 * klant").
 *
 * Made from what the model asked (fromInput) when the file is offered, and from
 * what was kept (fromStored) when it is downloaded, by the same checks, so the
 * file can never hold what the offer would have been refused.
 */
final class Sheet
{
    public const MAX_SHEETS = 10;

    private const MAX_TABS = 30;

    private const KEYS = ['kind', 'where', 'columns', 'labels', 'offer', 'sort', 'descending', 'split_by', 'title'];

    public readonly Conditions $conditions;

    public readonly Columns $columns;

    private readonly Builder $query;

    /** @var array<int, array{title: string, query: Builder}>|null */
    private ?array $tabs = null;

    /**
     * @param  class-string<Model>  $class
     * @param  array<int, mixed>  $where
     * @param  array<int, mixed>  $fields
     * @param  array<string, string>  $labels
     */
    private function __construct(
        public readonly string $class,
        private readonly User $user,
        public readonly array $where,
        array $fields,
        private readonly array $labels,
        public readonly ?string $sort,
        public readonly bool $descending,
        public readonly ?string $split_by,
        public readonly ?string $title,
    ) {
        $this->conditions = new Conditions($class, $user);
        $this->columns = new Columns($class, $user, $fields, $labels);
        $this->query = $this->columns->sort($this->conditions->query($where), $sort, $descending);

        if ($split_by !== null) {
            $this->tabs();
        }
    }

    /** One sheet as the model described it; a Refusal says what is wrong with it. */
    public static function fromInput(User $user, mixed $input): self
    {
        if (!is_array($input) || array_is_list($input)) {
            throw new Refusal('Elk blad is een object met kind, columns en eventueel where, labels, offer, sort, descending, split_by en title.');
        }

        $unknown = array_diff(array_keys($input), self::KEYS);

        if ($unknown !== []) {
            throw new Refusal('Onbekend in een blad: ' . implode(', ', $unknown) . '. Een blad kent: ' . implode(', ', self::KEYS) . '.');
        }

        /**
         * A part given in the wrong shape is refused, not left out: a filter the
         * model sent as a string would otherwise become a file of every record.
         */
        foreach (['where' => 'een lijst', 'columns' => 'een lijst', 'offer' => 'een lijst', 'labels' => 'een object'] as $key => $shape) {
            if (array_key_exists($key, $input) && $input[$key] !== null && !is_array($input[$key])) {
                throw new Refusal('"' . $key . '" is ' . $shape . ', geen tekst.');
            }
        }

        foreach (['kind', 'sort', 'split_by', 'title'] as $key) {
            if (array_key_exists($key, $input) && $input[$key] !== null && !is_string($input[$key])) {
                throw new Refusal('"' . $key . '" is tekst.');
            }
        }

        $text = fn (string $key) => is_string($input[$key] ?? null) && trim($input[$key]) !== '' ? trim($input[$key]) : null;

        return new self(
            RecordKinds::resolve($text('kind'), $user),
            $user,
            $input['where'] ?? [],
            $input['columns'] ?? [],
            $input['labels'] ?? [],
            $text('sort'),
            filter_var($input['descending'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $text('split_by'),
            $text('title'),
        );
    }

    /**
     * One sheet as it was kept, with the columns somebody ticked on the card
     * instead of the proposed ones when they changed them.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<int, mixed>|null  $fields
     */
    public static function fromStored(User $user, array $stored, ?array $fields = null): self
    {
        /** Made for this person earlier; downloaded now, so read now with what they may read now. */
        if (!RecordKinds::isReadable($stored['kind']) || !RecordKinds::mayRead($stored['kind'], $user)) {
            throw new ClosedToThisPerson('Je mag ' . RecordKinds::plural($stored['kind']) . ' niet (meer) lezen, dus dit bestand kan niet gemaakt worden.');
        }

        return new self(
            $stored['kind'],
            $user,
            $stored['where'] ?? [],
            $fields ?? array_column($stored['columns'] ?? [], 'field'),
            [...($stored['labels'] ?? []), ...array_column($stored['columns'] ?? [], 'label', 'field')],
            $stored['sort'] ?? null,
            (bool) ($stored['descending'] ?? false),
            $stored['split_by'] ?? null,
            $stored['title'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    public function toStored(): array
    {
        return [
            'kind' => $this->class,
            'where' => $this->where,
            'columns' => $this->columns->specs(),
            'labels' => $this->labels,
            'sort' => $this->sort,
            'descending' => $this->descending,
            'split_by' => $this->split_by,
            'title' => $this->title,
        ];
    }

    /** The sheet's name: the title it was given, or what its conditions say. */
    public function name(): string
    {
        return $this->title ?? $this->conditions->describe($this->where);
    }

    public function count(): int
    {
        return $this->conditions->count($this->query);
    }

    /** @return array<int, array<string, mixed>> */
    public function preview(int $rows): array
    {
        return $this->columns->asShown($this->columns->rows($this->query, $rows));
    }

    /**
     * The worksheets this sheet becomes: one, or one per value of split_by, each
     * named after its value (the name behind a foreign key, as everywhere).
     *
     * @return array<int, array{title: string, query: Builder}>
     */
    public function tabs(): array
    {
        return $this->tabs ??= $this->split();
    }

    /**
     * One tab, or one per value. No records left to split is one empty tab with
     * the headers: a workbook without a sheet is not a file Excel opens.
     *
     * @return array<int, array{title: string, query: Builder}>
     */
    private function split(): array
    {
        if ($this->split_by === null) {
            return [['title' => $this->name(), 'query' => $this->query]];
        }

        $fields = new Fields($this->class, $this->user);

        if (!isset($fields->columns()[$this->split_by])) {
            throw new Refusal('Splitsen kan op een veld van een ' . RecordKinds::noun($this->class) . ' zelf. '
                . ($fields->refusal($this->split_by) ?? ''));
        }

        $grouped = $this->conditions->group($this->query, $this->split_by);

        if ($grouped['more'] || count($grouped['groups']) > self::MAX_TABS) {
            throw new Refusal('Per waarde van "' . $this->split_by . '" splitsen geeft meer dan ' . self::MAX_TABS
                . ' tabbladen. Kies een ander veld of minder records.');
        }

        $column = $this->query->qualifyColumn($this->split_by);
        $boolean = $fields->type($this->split_by) === 'boolean';

        $tabs = array_map(fn (array $group) => [
            'title' => $group['naam'] ?? match (true) {
                $group[$this->split_by] === null || $group[$this->split_by] === '' => '(leeg)',
                $boolean => $group[$this->split_by] ? 'Ja' : 'Nee',
                default => (string) $group[$this->split_by],
            },
            'query' => $group[$this->split_by] === null
                ? (clone $this->query)->whereNull($column)
                : (clone $this->query)->where($column, $group[$this->split_by]),
        ], $grouped['groups']);

        usort($tabs, fn (array $a, array $b) => strnatcasecmp($a['title'], $b['title']));

        return $tabs === [] ? [['title' => $this->name(), 'query' => $this->query]] : $tabs;
    }
}
