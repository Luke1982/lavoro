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
        $hidden = $count === 0 ? $this->hidden($where) : [];

        if ($where === [] || ($hidden !== [] && self::seesNone($this->class, $this->user))) {
            return $hidden;
        }

        try {
            return array_values(array_filter([
                ...$hidden,
                ...($count === 0 ? [...$this->whyNone($where), $this->elsewhere($where)] : [$this->whetherAll($count)]),
                ...array_map(fn (int $index) => $this->emptyLeftOut($where, $index), array_keys($where)),
            ]));
        } catch (Refusal) {
            return $hidden;
        }
    }

    /**
     * Nothing, because there is nothing this person may see: a planner without
     * the right to read colleagues got "0 medewerkers" and passed it on as
     * "er is niemand die zo heet". That is a different answer, said differently.
     *
     * @return array<int, string>
     */
    private function hidden(array $where): array
    {
        if (self::seesNone($this->class, $this->user)) {
            return ['Deze gebruiker mag geen ' . RecordKinds::plural($this->class) . ' zien: 0 betekent hier niet zichtbaar, niet dat ze er niet zijn. '
                . 'Zeg dat in één gewone zin, zonder rechtenadvies, en doe meteen wat wel kan.'];
        }

        /**
         * A monteur sees his own werkbonnen; "hoeveel bonnen heeft Bas nog open"
         * came back 0 and was passed on as Bas having none.
         */
        $notes = RecordKinds::isPartlyVisible($this->class, $this->user)
            ? ['Deze gebruiker ziet een deel van de ' . RecordKinds::plural($this->class) . ' (het eigen deel): 0 is binnen dat deel. '
                . 'Gaat de vraag over een collega of het hele bedrijf, zeg dan in één zin dat je dat niet kunt inzien, niet dat er geen zijn.']
            : [];

        foreach ($where as $condition) {
            $name = is_array($condition) ? ($condition['has'] ?? $condition['count'] ?? null) : null;
            $relation = is_string($name) ? Fields::relationOf($this->class, $name) : null;

            if ($relation !== null && self::seesNone($relation->getRelated()::class, $this->user)) {
                $notes[] = 'Via "' . $name . '" kijkt een voorwaarde naar ' . RecordKinds::plural($relation->getRelated()::class)
                    . ', en die mag deze gebruiker niet zien (behalve zichzelf): 0 betekent hier niet zichtbaar.';
            }
        }

        return $notes;
    }

    /** Whether records of this kind exist and this person may see none of them. */
    private static function seesNone(string $class, User $user): bool
    {
        if (!RecordKinds::isReadable($class)) {
            return false;
        }

        return !RecordKinds::query($class, $user)->exists() && $class::query()->exists();
    }

    /**
     * A word that is nowhere in this kind may well be in another: searched for
     * among the projecten, "subsidie" was in the title of a mijlpaal.
     */
    private function elsewhere(array $where): ?string
    {
        foreach ($where as $condition) {
            $word = match (true) {
                !is_array($condition) => null,
                isset($condition['text']) => $condition['text'],
                strtolower((string) ($condition['op'] ?? '')) === 'like' && is_string($condition['value'] ?? null) => $condition['value'],
                default => null,
            };

            $counts = is_string($word) ? (new TextSearch($this->user))->counts($word, $this->class) : [];

            if ($counts !== []) {
                return '"' . $word . '" staat wel in: ' . implode(', ', array_map(fn (string $noun, int $count) => $noun . ' ' . $count, array_keys($counts), $counts))
                    . '. Zoek daar (search_everywhere of read_records met die soort).';
            }
        }

        return null;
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
            $alone = [];
            $empty = [];

            /** Each on its own: "zonder X: 11" was read as "with X: 11", and the one that found nothing was blamed on the other. */
            foreach ($where as $condition) {
                $described = preg_replace('/^waarbij /', '', $this->conditions->describeCondition($condition));
                $count = $this->conditions->count($this->conditions->query([$condition]));
                $alone[] = $described . ': ' . $count;

                if ($count === 0) {
                    $empty[] = $described;
                }
            }

            $notes[] = 'Geen enkele ' . RecordKinds::noun($this->class) . ' voldoet aan alles samen. Elke voorwaarde los: '
                . implode('; ', $alone) . '.'
                . ($empty === [] ? ' Los vinden ze elk wel iets; samen niet.' : ' Zelf al niets vindt: ' . implode('; ', $empty) . '.');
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
