<?php

namespace App\Domain\Assistant\Reading;

use App\Exceptions\Refusal;
use App\Models\User;
use App\Support\Spreadsheets\SheetWriter;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One worksheet of an assistant spreadsheet, as one person may read it: the
 * records of one kind that meet the conditions, in the chosen columns, sorted,
 * and on request split into a tab per value of one field ("per fase", "per
 * klant"), with on request the records of a relation under each row
 * (SheetDetails): the monteurs and their hours under every werkbon.
 *
 * Made from what the model asked (fromInput) when the file is offered, and from
 * what was kept (fromStored) when it is downloaded, by the same checks, so the
 * file can never hold what the offer would have been refused.
 */
final class Sheet
{
    public const MAX_SHEETS = 10;

    private const MAX_TABS = 30;

    private const KEYS = ['kind', 'where', 'columns', 'labels', 'offer', 'sort', 'descending', 'split_by', 'title', 'details'];

    /** Details the model sees per record in the preview: enough to tell the columns are right. */
    private const DETAILS_IN_PREVIEW = 5;

    /** Records read at a time when each has details: a long list is never in memory all at once. */
    private const RECORDS_PER_ROUND = 100;

    public readonly Conditions $conditions;

    public readonly Columns $columns;

    private readonly Builder $query;

    /** @var array<int, array{title: string, query: Builder}>|null */
    private ?array $tabs = null;

    private ?int $count = null;

    /** @var array<int, string> what Conditions::resolve() read differently in where */
    public array $read_as = [];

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
        public readonly ?SheetDetails $details,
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
            throw new Refusal('Elk blad is een object met kind, columns en eventueel where, labels, offer, sort, descending, split_by, title en details.');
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
        $class = RecordKinds::resolve($text('kind'), $user);
        $details = ($input['details'] ?? null) === null ? null : SheetDetails::fromInput($class, $user, $input['details']);
        $resolver = new Conditions($class, $user);
        $where = $resolver->resolve($input['where'] ?? []);

        /**
         * Only some records under each row ("met daaronder de open storingen")
         * means the rows that have some: a file of 600 machines of which 590 say
         * "geen storingen" is not what was asked. keep_empty keeps them all.
         */
        $described = is_array($input['details'] ?? null) && array_is_list($input['details']) ? ($input['details'][0] ?? null) : ($input['details'] ?? null);

        if ($details !== null && $details->where !== [] && !filter_var($described['keep_empty'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $where[] = ['has' => $details->relation, 'where' => $details->where];
        }

        $sheet = new self(
            $class,
            $user,
            $where,
            $input['columns'] ?? [],
            $input['labels'] ?? [],
            $text('sort'),
            filter_var($input['descending'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $text('split_by'),
            $text('title'),
            $details,
        );
        $sheet->read_as = array_values(array_unique([...$resolver->readAs(), ...($details->read_as ?? [])]));

        return $sheet;
    }

    /**
     * One sheet as it was kept, with the columns somebody ticked on the card
     * instead of the proposed ones when they changed them, for the sheet and for
     * the details under each row.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<int, mixed>|null  $fields
     * @param  array<int, mixed>|null  $detail_fields
     */
    public static function fromStored(User $user, array $stored, ?array $fields = null, ?array $detail_fields = null): self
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
            isset($stored['details']) ? SheetDetails::fromStored($stored['kind'], $user, $stored['details'], $detail_fields) : null,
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
            'details' => $this->details?->toStored(),
        ];
    }

    /** The sheet's name: the title it was given, or what its conditions say. */
    public function name(): string
    {
        return $this->title ?? $this->conditions->describe($this->where);
    }

    public function count(): int
    {
        return $this->count ??= $this->conditions->count($this->query);
    }

    /**
     * The lines the sheet takes in the file: a row per record, and with details
     * the lines under each record as well. Exact up to $up_to, and more than that
     * beyond it, without reading further.
     */
    public function lines(int $up_to): int
    {
        if ($this->details === null) {
            return $this->count();
        }

        return $this->details->countsUnder($this->query, $up_to)->sum(fn (int $count) => SheetWriter::linesFor(
            min($count, SheetDetails::MAX_PER_RECORD),
            $this->details->note($count) !== null,
        ));
    }

    /**
     * The first rows as a person would read them, each with the first of its
     * details under "eronder".
     *
     * @return array<int, array<string, mixed>>
     */
    public function preview(int $rows): array
    {
        if ($this->details === null) {
            return $this->columns->asShown($this->columns->rows($this->query, $rows));
        }

        $preview = [];

        foreach ($this->groups($this->query, $rows) as $group) {
            $preview[] = [
                ...$this->columns->asShown([$group['row']])[0],
                'eronder' => $this->details->columns->asShown(array_slice($group['details'], 0, self::DETAILS_IN_PREVIEW)),
                ...(count($group['details']) > self::DETAILS_IN_PREVIEW ? ['eronder_aantal' => count($group['details'])] : []),
                ...($group['note'] === null ? [] : ['eronder_opmerking' => $group['note']]),
            ];

            if (count($preview) === $rows) {
                break;
            }
        }

        return $preview;
    }

    /**
     * Writes the rows of one tab, at most $budget lines, and says how many lines
     * of the file it took. With details every record comes with the lines under
     * it, and one whose lines would not fit any more is left out whole; only the
     * first is written whatever it takes, so a file is never empty for one long
     * record. A tab that has to stop takes the whole budget, so no later tab can
     * fill the gap it leaves with records from further down.
     */
    public function write(SheetWriter $writer, Builder $query, int $budget): int
    {
        if ($this->details === null) {
            $rows = $this->columns->rows($query, $budget);
            $writer->table($this->columns->headers(), $rows);

            return count($rows);
        }

        $groups = [];
        $used = 0;

        foreach ($this->groups($query) as $group) {
            $lines = SheetWriter::linesFor(count($group['details']), $group['note'] !== null);

            if ($groups !== [] && $used + $lines > $budget) {
                $used = $budget;

                break;
            }

            $groups[] = $group;
            $used += $lines;
        }

        $writer->grouped($this->columns->headers(), $this->details->columns->headers(), $groups);

        return $used;
    }

    /**
     * The records with their details, in the sheet's order, a round at a time:
     * whoever stops reading stops the queries.
     *
     * @return Generator<int, array{row: array<string, mixed>, details: array<int, array<string, mixed>>, note: ?string}>
     */
    private function groups(Builder $query, int $per_round = self::RECORDS_PER_ROUND): Generator
    {
        for ($offset = 0; ; $offset += $per_round) {
            $records = (clone $query)->offset($offset)->limit($per_round)->get();
            $rows = $this->columns->rowsOf($records);

            foreach ($this->details->under($records) as $index => $under) {
                yield ['row' => $rows[$index], 'details' => $under['rows'], 'note' => $under['note']];
            }

            if ($records->count() < $per_round) {
                return;
            }
        }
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
