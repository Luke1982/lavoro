<?php

namespace App\Domain\Assistant\Reading;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A state a record is in that no column holds but the application already
 * knows how to ask for: a contract is "actief" when it is not cancelled,
 * started and not yet ended, which is the model's own active() scope.
 *
 * People ask by the state ("klanten zonder lopend contract"); the model, given
 * only columns, rebuilt it from dates and got it wrong (155 where there were
 * 61). A model declares its states in assistantStates(), each value as the
 * scope that selects it, and from then on the assistant can filter on them,
 * group by them and put them in a spreadsheet like any field, without a tool
 * being touched and without a second copy of the rule.
 *
 * The values of one state are exclusive and together hold every record:
 * StatesTest checks it for every state declared.
 */
final class State
{
    /**
     * @param  array<string, Closure(Builder): mixed>  $values  each value with the scope that selects it
     * @param  array<string, string>  $aliases  other words people use, word => value
     */
    public function __construct(
        public readonly string $label,
        public readonly string $explanation,
        private readonly array $values,
        public readonly array $aliases = [],
    ) {}

    /**
     * A state that is or is not: "nee" is every record "ja" does not select,
     * so the two never miss one between them.
     *
     * @param  Closure(Builder): mixed  $yes
     * @param  array<string, string>  $aliases
     */
    public static function yesNo(string $label, string $explanation, Closure $yes, array $aliases = []): self
    {
        return new self($label, $explanation, [
            'ja' => $yes,
            'nee' => fn (Builder $query) => $query->whereNotIn(
                $query->getModel()->getQualifiedKeyName(),
                tap($query->getModel()->newQuery()->select($query->getModel()->getQualifiedKeyName()), $yes),
            ),
        ], $aliases);
    }

    /**
     * The states a kind declares, by name.
     *
     * @param  class-string<Model>  $class
     * @return array<string, self>
     */
    public static function forKind(string $class): array
    {
        return method_exists($class, 'assistantStates') ? $class::assistantStates() : [];
    }

    /** @return array<int, string> */
    public function values(): array
    {
        return array_keys($this->values);
    }

    /** The value a word stands for: the value itself, an alias, or yes and no in any spelling; null for none. */
    public function valueFor(mixed $word): ?string
    {
        if (is_bool($word) || is_int($word)) {
            $word = $word ? 'ja' : 'nee';
        }

        $word = mb_strtolower(trim((string) $word));
        $word = ['true' => 'ja', 'false' => 'nee', 'yes' => 'ja', 'no' => 'nee', '1' => 'ja', '0' => 'nee'][$word] ?? $word;

        foreach ($this->values() as $value) {
            if (mb_strtolower($value) === $word) {
                return $value;
            }
        }

        foreach ($this->aliases as $alias => $value) {
            if (mb_strtolower($alias) === $word) {
                return $value;
            }
        }

        return null;
    }

    /** What this state can be, for a refusal or the catalogue: "actief, verlopen (ook: lopend = actief)". */
    public function choices(): string
    {
        $aliases = array_map(fn (string $alias, string $value) => $alias . ' = ' . $value, array_keys($this->aliases), $this->aliases);

        return implode(', ', $this->values()) . ($aliases === [] ? '' : ' (ook: ' . implode(', ', $aliases) . ')');
    }

    /** Narrows the query to the records in one of these values. */
    public function apply(Builder $query, array $values): Builder
    {
        return $query->where(function (Builder $any) use ($values) {
            foreach ($values as $value) {
                $any->orWhere(fn (Builder $one) => ($this->values[$value])($one));
            }
        });
    }

    /**
     * The value of each record, keyed by its key.
     *
     * @param  Collection<int, Model>  $records
     * @return array<int|string, string>
     */
    public function of(Collection $records): array
    {
        if ($records->isEmpty()) {
            return [];
        }

        $model = $records->first();
        $found = [];

        foreach ($this->values as $value => $scope) {
            $query = $model->newQuery()->whereKey($records->modelKeys());
            $scope($query);

            foreach ($query->pluck($model->getQualifiedKeyName()) as $key) {
                $found[$key] ??= $value;
            }
        }

        return $found;
    }
}
