<?php

namespace App\Domain\Assistant\Reading;

use App\Exceptions\Refusal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What is odd about a result, said next to it: no record meets the conditions
 * and which one let none through, every record meets them, a comparison that
 * leaves out the records with the field empty.
 *
 * A count of 0 for "machines van merk Mitsubishi" is a correct answer to a
 * wrong question, and the model passed it on as "er zijn er geen". Told which
 * condition counted nothing and which values the field does hold, it asks
 * again; told nothing, it cannot tell a real nothing from a mistake. It reads
 * the numbers; it does not decide anything.
 */
final class Diagnosis
{
    private const MAX_PARTS = 6;

    private const TOP_VALUES = 8;

    private readonly Conditions $conditions;

    /** @param  class-string<Model>  $class */
    public function __construct(private readonly string $class, private readonly User $user)
    {
        $this->conditions = new Conditions($class, $user);
    }

    /**
     * The notes for a result of $count records under these conditions; none when
     * nothing is odd.
     *
     * @param  array<int, mixed>  $where  as resolve() left them
     * @return array<int, string>
     */
    public function of(array $where, int $count): array
    {
        if ($where === []) {
            return [];
        }

        try {
            return array_values(array_filter([
                ...($count === 0 ? $this->whyNone($where) : [$this->whetherAll($count)]),
                ...array_map(fn (int $index) => $this->emptyLeftOut($where, $index), array_keys($where)),
            ]));
        } catch (Refusal) {
            return [];
        }
    }

    private function whetherAll(int $count): ?string
    {
        $total = RecordKinds::query($this->class, $this->user)->count();

        return $total > 1 && $count === $total
            ? 'Alle ' . $total . ' ' . RecordKinds::plural($this->class) . ' voldoen: de voorwaarden laten niets weg. Klopt dat met de vraag?'
            : null;
    }

    /** @return array<int, string> */
    private function whyNone(array $where): array
    {
        $notes = [];

        if (count($where) > 1 && count($where) <= self::MAX_PARTS) {
            $without = [];

            foreach (array_keys($where) as $index) {
                $rest = array_values(array_diff_key($where, [$index => true]));
                $without[] = '(' . preg_replace('/^waarbij /', '', $this->conditions->describeCondition($where[$index])) . ') '
                    . $this->conditions->count($this->conditions->query($rest));
            }

            $notes[] = 'Geen enkele ' . RecordKinds::noun($this->class) . ' voldoet aan alles samen. Zonder één van de voorwaarden: '
                . implode('; ', $without) . '.';
        }

        foreach ($where as $condition) {
            if (count($where) > 1 && $this->conditions->count($this->conditions->query([$condition])) > 0) {
                continue;
            }

            $notes[] = $this->valuesHeld($condition);
            $notes[] = $this->range($condition);
        }

        return $notes;
    }

    /** For a text field that matched nothing: the values it does hold, most used first. */
    private function valuesHeld(mixed $condition): ?string
    {
        if (!is_array($condition) || !is_string($condition['field'] ?? null)
            || !in_array(strtolower(trim((string) ($condition['op'] ?? '='))), ['=', 'in', 'like'], true)) {
            return null;
        }

        $class = $this->class;
        $column = $condition['field'];

        if (str_contains($column, '.')) {
            [$relation_name, $column] = explode('.', $column, 2);
            $relation = Fields::relationOf($this->class, $relation_name);

            if ($relation === null || str_contains($column, '.')) {
                return null;
            }

            $class = $relation->getRelated()::class;
        }

        $fields = new Fields($class, $this->user);

        if (!RecordKinds::mayRead($class, $this->user) || !isset($fields->columns()[$column])
            || $fields->refusal($column) !== null || $fields->type($column) !== 'text') {
            return null;
        }

        $query = RecordKinds::query($class, $this->user);
        $qualified = $query->qualifyColumn($column);
        $held = $query->reorder()
            ->whereNotNull($qualified)
            ->where($qualified, '!=', '')
            ->groupBy($qualified)
            ->selectRaw($query->getQuery()->getGrammar()->wrap($qualified) . ' as waarde, count(*) as aantal')
            ->orderByDesc('aantal')
            ->limit(self::TOP_VALUES)
            ->toBase()
            ->get();

        if ($held->isEmpty()) {
            return null;
        }

        if ((int) $held->first()->aantal === 1) {
            return strtolower(trim((string) ($condition['op'] ?? '='))) === 'like' ? null : 'Geen ' . RecordKinds::noun($class) . ' heeft ' . mb_strtolower($fields->label($column))
                . ' ' . json_encode($condition['value'] ?? null, JSON_UNESCAPED_UNICODE) . ', of iets wat erop lijkt.';
        }

        return 'Wat ' . RecordKinds::noun($class) . ' ' . mb_strtolower($fields->label($column)) . ' wel bevat (meest gebruikt eerst): '
            . $held->map(fn ($row) => '"' . $row->waarde . '" (' . $row->aantal . ')')->implode(', ') . '.';
    }

    /** For a date or a number that matched nothing: from where to where it runs. */
    private function range(mixed $condition): ?string
    {
        if (!is_array($condition) || !is_string($condition['field'] ?? null) || str_contains($condition['field'], '.')
            || !in_array(strtolower(trim((string) ($condition['op'] ?? '='))), ['=', '<', '>', '<=', '>=', 'in'], true)) {
            return null;
        }

        $fields = new Fields($this->class, $this->user);
        $column = $condition['field'];

        if (!isset($fields->columns()[$column]) || $fields->refusal($column) !== null
            || !in_array($fields->type($column), ['date', 'moment', 'number'], true)) {
            return null;
        }

        $query = RecordKinds::query($this->class, $this->user);
        $qualified = $query->qualifyColumn($column);
        $lowest = (clone $query)->reorder()->min($qualified);
        $highest = (clone $query)->reorder()->max($qualified);

        if ($lowest === null) {
            return 'Geen enkele ' . RecordKinds::noun($this->class) . ' heeft ' . mb_strtolower($fields->label($column)) . ' ingevuld.';
        }

        $shown = fn ($value) => $fields->type($column) === 'number' ? $value + 0 : substr((string) $value, 0, 10);

        return ucfirst(mb_strtolower($fields->label($column))) . ' van ' . RecordKinds::plural($this->class) . ' loopt van '
            . $shown($lowest) . ' tot ' . $shown($highest) . '.';
    }

    /**
     * A comparison on a field of the kind itself that some of the records it
     * would apply to leave empty: "voor 1 juni" leaves out the werkbonnen without
     * a date, "niet Daikin" takes them in. Said with how many, so the answer can
     * say it, or the question can go another way.
     */
    private function emptyLeftOut(array $where, int $index): ?string
    {
        $condition = $where[$index];

        if (!is_array($condition) || !is_string($condition['field'] ?? null) || str_contains($condition['field'], '.')) {
            return null;
        }

        $op = strtolower(trim((string) ($condition['op'] ?? '=')));
        $turned = in_array($condition['not'] ?? false, [true, 1, '1', 'true', 'ja'], true);
        $leaves_out = in_array($op, ['<', '>', '<=', '>='], true) && !$turned;
        $takes_in = $op === '!=' || ($turned && in_array($op, ['=', 'in', 'like', '<', '>', '<=', '>='], true));

        if (!$leaves_out && !$takes_in) {
            return null;
        }

        $fields = new Fields($this->class, $this->user);

        if (!isset($fields->columns()[$condition['field']]) || $fields->refusal($condition['field']) !== null) {
            return null;
        }

        $rest = array_values(array_diff_key($where, [$index => true]));
        $empty = $this->conditions->count($this->conditions->query([...$rest, ['field' => $condition['field'], 'op' => 'empty']]));

        if ($empty === 0) {
            return null;
        }

        $one = $empty === 1;

        return $empty . ' ' . ($one ? RecordKinds::noun($this->class) . ' heeft' : RecordKinds::plural($this->class) . ' hebben') . ' geen '
            . mb_strtolower($fields->label($condition['field'])) . ' en ' . ($leaves_out ? ($one ? 'valt' : 'vallen') . ' daardoor buiten de telling.' : ($one ? 'telt' : 'tellen') . ' daardoor mee.');
    }
}
