<?php

namespace App\Support;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * The column a list is sorted on, chosen by clicking its title, and how to sort on it.
 *
 * A list names its sortable columns once, as a key with what it sorts on:
 *
 * - 'order_date': a column of the list's own table;
 * - 'customer.name': a column of a record it belongs to, as many steps deep as
 *   needed ('asset.product.brand.name'), read with a subquery so nothing is joined;
 * - ListSort::selected('open_tickets_count'): a value the query selects itself, a withCount;
 * - ListSort::value(fn () => Event::selectRaw('min(start)')...): a value read with a subquery
 *   of its own, for what no belongs-to step reaches;
 * - ListSort::inCaseOrder('status', TicketStatusses::class): an enum column in the
 *   order its cases are written, not in alphabetical order;
 * - a Closure (Builder $query, string $direction) for anything else.
 *
 * Empty values, null or blank, come last in both directions, so a sort never opens
 * on a page of blanks. Without a chosen column the list keeps its own order. The
 * primary key always breaks ties, so paging never shows a record twice or skips one.
 */
final class ListSort
{
    public const DIRECTIONS = ['asc', 'desc'];

    /**
     * @param  array<string, string|Closure(Builder, string): mixed>  $columns
     */
    public function __construct(
        private readonly array $columns,
        public readonly ?string $column,
        public readonly string $direction = 'asc',
    ) {
        if (!in_array($direction, self::DIRECTIONS, true)) {
            throw new InvalidArgumentException('A list sorts asc or desc, not ' . $direction . '.');
        }
    }

    /**
     * Sorts the query on the chosen column, or in the list's own order when none is chosen.
     *
     * @param  (Closure(Builder): mixed)|null  $otherwise  The list's own order.
     */
    public function apply(Builder $query, ?Closure $otherwise = null): Builder
    {
        $sorts_on = $this->column === null ? null : ($this->columns[$this->column] ?? null);

        match (true) {
            $sorts_on instanceof Closure => $sorts_on($query, $this->direction),
            is_string($sorts_on) => $this->sortOn($query, $sorts_on),
            $otherwise !== null => $otherwise($query),
            default => null,
        };

        $ties = $sorts_on === null ? 'desc' : $this->direction;

        return $query->orderBy($query->getModel()->getQualifiedKeyName(), $ties);
    }

    /**
     * Sorts an enum column in the order its cases are written: a priority from
     * low to high, a status along its course, never by the alphabet.
     *
     * @param  class-string<BackedEnum>  $enum
     * @return Closure(Builder, string): void
     */
    public static function inCaseOrder(string $column, string $enum): Closure
    {
        return function (Builder $query, string $direction) use ($column, $enum) {
            $values = array_map(fn (BackedEnum $case) => $case->value, $enum::cases());
            $wrapped = self::wrap($query, $column);
            $placeholders = implode(', ', array_fill(0, count($values), '?'));

            $query->orderByRaw(self::isEmpty($wrapped))
                ->orderByRaw('field(' . $wrapped . ', ' . $placeholders . ') ' . $direction, $values);
        };
    }

    /**
     * Sorts on a value the query selects itself under this name, such as a withCount.
     *
     * @return Closure(Builder, string): void
     */
    public static function selected(string $alias): Closure
    {
        return fn (Builder $query, string $direction) => $query->orderBy($alias, $direction);
    }

    /**
     * Sorts on a value read with a subquery, correlated to the list's table: the
     * first appointment of a werkbon, say. Empty values still come last.
     *
     * @param  Closure(): Builder  $subquery
     * @return Closure(Builder, string): void
     */
    public static function value(Closure $subquery): Closure
    {
        return fn (Builder $query, string $direction) => self::emptiesLast($query, $subquery(), $direction);
    }

    private function sortOn(Builder $query, string $path): void
    {
        $steps = explode('.', $path);

        if (count($steps) === 1) {
            $query->orderByRaw(self::isEmpty(self::wrap($query, $path)))
                ->orderBy($query->qualifyColumn($path), $this->direction);

            return;
        }

        self::emptiesLast($query, self::valueOf($query->getModel(), $steps), $this->direction);
    }

    /** A column of the list's own table, named with its table and quoted for raw SQL. */
    private static function wrap(Builder $query, string $column): string
    {
        return $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));
    }

    /** Null or blank: an invoice number cleared in a form is stored as '' and is just as empty. */
    private static function isEmpty(string $sql): string
    {
        return 'nullif(trim(' . $sql . "), '') is null";
    }

    private static function emptiesLast(Builder $query, Builder $value, string $direction): void
    {
        $sql = '(' . $value->toSql() . ')';

        $query->orderByRaw(self::isEmpty($sql), $value->getBindings())
            ->orderByRaw($sql . ' ' . $direction, $value->getBindings());
    }

    /**
     * The subquery reading a column of a record this one belongs to, through as many
     * belongs-to steps as the path has. A step back into the same table would need
     * an alias the subquery does not give it, so it is refused rather than sorting
     * on the wrong record; ListSort::value() reaches it with an alias of its own.
     *
     * @param  array<int, string>  $steps  Relation names, ending in the column.
     */
    private static function valueOf(Model $model, array $steps): Builder
    {
        $relation = $model->{array_shift($steps)}();

        if (!$relation instanceof BelongsTo) {
            throw new InvalidArgumentException('A list can only sort on a record it belongs to, not on ' . $relation::class . '.');
        }

        $related = $relation->getRelated();

        if ($related->getTable() === $model->getTable()) {
            throw new InvalidArgumentException('A list cannot sort through ' . $model::class . ' to itself without an alias.');
        }

        $value = $related->newQueryWithoutScopes()
            ->whereColumn($related->qualifyColumn($relation->getOwnerKeyName()), $relation->getQualifiedForeignKeyName())
            ->limit(1);

        return count($steps) === 1
            ? $value->select($related->qualifyColumn($steps[0]))
            : $value->selectSub(self::valueOf($related, $steps), 'sort_value');
    }
}
