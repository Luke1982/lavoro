<?php

namespace App\Domain\Assistant\Reading;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * How one kind reaches another when it has no relation to it of its own: a
 * machine reaches its werkbonnen through its storingen, its keuringen and the
 * taak that placed it. The model asked for "machines met een werkbon" has to
 * know those roads; it guessed one, or wrote a rule for one in the prompt. The
 * relations of the models know them all.
 *
 * Only the shortest roads count, up to three steps, and only through kinds
 * that connect records (RecordKinds::CONNECTING). A road that reaches a kind
 * that holds records (RecordKinds::HOLDERS: a klant, a contract) only goes on
 * to one record from there: a machine's klant's werkbonnen are the klant's,
 * not the machine's. A relation that is a narrowed copy of another
 * (openTickets beside tickets) is not a road of its own.
 */
final class Paths
{
    private const MAX_STEPS = 3;

    private const MAX_ROADS = 4;

    /** The most roads every() goes along at once, each one loaded per record. */
    private const MAX_EVERY = 12;

    /** @var array<string, array<string, array{0: class-string<Model>, 1: bool}>> */
    private static array $steps = [];

    /**
     * The shortest roads from one kind to another, as lists of relation names.
     *
     * @param  class-string<Model>  $from
     * @param  class-string<Model>  $to
     * @return array<int, array<int, string>>
     */
    public static function between(string $from, string $to, User $user, bool $every = false): array
    {
        $roads = [[$from, [], false, [$from]]];
        $all = [];

        for ($length = 1; $length <= self::MAX_STEPS; $length++) {
            $found = [];
            $next = [];

            foreach ($roads as [$class, $path, $at_holder, $seen]) {
                foreach (self::stepsOf($class) as $name => [$related, $to_one]) {
                    if (($at_holder && !$to_one) || in_array($related, $seen, true) || !RecordKinds::mayRead($related, $user)) {
                        continue;
                    }

                    if ($related === $to) {
                        $found[] = [...$path, $name];

                        continue;
                    }

                    if (in_array($related, RecordKinds::CONNECTING, true)) {
                        $next[] = [$related, [...$path, $name], in_array($related, RecordKinds::HOLDERS, true), [...$seen, $related]];
                    }
                }
            }

            if ($found !== [] && !$every) {
                return array_slice($found, 0, self::MAX_ROADS);
            }

            $all = [...$all, ...$found];
            $roads = $next;
        }

        return $all;
    }

    /**
     * Every road from one kind to another, up to three steps, the shortest
     * first: a foto reaches a klant through its werkbon or machine in two
     * steps, through its storing in three, and through the werkbon of its
     * afspraak where the afspraak names no klant itself. Where the shortest
     * roads include one that gives a single record at every step, those are
     * the answer (a werkbon's klant, a storing's machine's or werkbon's
     * klant). Without a road through connecting kinds, the one-record steps
     * upward (a machine's merk is its product's). Only toward a kind that
     * holds records (RecordKinds::HOLDERS) do the roads mean the same thing;
     * Conditions asks this only for those.
     *
     * @param  class-string<Model>  $from
     * @param  class-string<Model>  $to
     * @return array<int, array<int, string>>
     */
    public static function every(string $from, string $to, User $user): array
    {
        $roads = self::between($from, $to, $user, true) ?: self::upward($from, $to, $user);
        $shortest = array_filter($roads, fn (array $road) => count($road) === count($roads[0] ?? []));
        $own = array_values(array_filter($shortest, fn (array $road) => self::givesOne($from, $road)));

        return array_slice($own !== [] ? $own : $roads, 0, self::MAX_EVERY);
    }

    /**
     * Whether a road gives one record at every step: a werkbon's klant is its
     * own, and its afspraken's klanten are not a second answer to it.
     *
     * @param  class-string<Model>  $from
     * @param  array<int, string>  $road
     */
    private static function givesOne(string $from, array $road): bool
    {
        $class = $from;

        foreach ($road as $name) {
            [$class, $to_one] = self::stepsOf($class)[$name];

            if (!$to_one) {
                return false;
            }
        }

        return true;
    }

    /**
     * A road in words, through the kinds it passes: "storingen → werkbon".
     *
     * @param  class-string<Model>  $from
     * @param  array<int, string>  $path
     */
    public static function inWords(string $from, array $path): string
    {
        $class = $from;
        $words = [];

        foreach ($path as $name) {
            [$class, $to_one] = self::stepsOf($class)[$name];
            $words[] = $to_one ? RecordKinds::noun($class) : RecordKinds::plural($class);
        }

        return implode(' → ', $words);
    }

    /**
     * Where a name that is no field or relation of this kind does lead, said
     * so it can be used as it stands: "productType" on a storing is "via
     * asset.product.productType". Asked with the relation of another kind
     * ("customer" on a storing, "executingUsers" on a rol) or a key to this
     * kind itself ("customer_id" on a klant), the model guessed again, one
     * round per guess, when the relations to follow were right there.
     *
     * @param  class-string<Model>  $from
     */
    public static function toward(string $from, string $name, User $user): ?string
    {
        $target = self::kindNamed($name);

        if ($target === null || !RecordKinds::isReadable($target) || !RecordKinds::mayRead($target, $user)) {
            return null;
        }

        if ($target === $from && str_ends_with($name, '_id')) {
            return '"' . $name . '" van een ' . RecordKinds::noun($from) . ' is zijn eigen id.';
        }

        $roads = self::between($from, $target, $user) ?: self::upward($from, $target, $user);

        if ($roads === []) {
            return null;
        }

        return '"' . $name . '" is een ' . RecordKinds::noun($target) . '; die bereik je via '
            . implode(' of via ', array_map(fn (array $road) => implode('.', $road), $roads)) . '.';
    }

    /**
     * The kind a name stands for: a Dutch noun, a model's own name in any
     * spelling ("productType", "customer_id", "events"), or the name of a
     * relation some kind has to it ("executingUsers", "closedBy").
     *
     * @return class-string<Model>|null
     */
    private static function kindNamed(string $name): ?string
    {
        if (($class = self::kindCalled($name)) !== null) {
            return $class;
        }

        foreach (array_keys(RecordKinds::readable()) as $class) {
            if (($relation = Fields::relationOf($class, $name)) !== null) {
                return $relation->getRelated()::class;
            }
        }

        return null;
    }

    /**
     * The kind a name stands for as a kind: a Dutch noun, or a model's own
     * name in any spelling ("assets", "productType", "customer_id").
     *
     * @return class-string<Model>|null
     */
    public static function kindCalled(string $name): ?string
    {
        if (($class = RecordKinds::classFor($name)) !== null) {
            return $class;
        }

        $base = Str::studly(Str::singular(preg_replace('/_id$/', '', $name)));

        foreach (array_keys(RecordKinds::readable()) as $class) {
            if (class_basename($class) === $base) {
                return $class;
            }
        }

        return null;
    }

    /**
     * The roads of only to-one steps, through any kind: a storing's
     * producttype is its machine's product's, one record at every step, so
     * nothing it passes changes what it means.
     *
     * @param  class-string<Model>  $from
     * @param  class-string<Model>  $to
     * @return array<int, array<int, string>>
     */
    private static function upward(string $from, string $to, User $user): array
    {
        $roads = [[$from, []]];

        for ($length = 1; $length <= self::MAX_STEPS; $length++) {
            $found = [];
            $next = [];

            foreach ($roads as [$class, $path]) {
                foreach (self::stepsOf($class) as $name => [$related, $to_one]) {
                    if (!$to_one || $related === $from || !RecordKinds::mayRead($related, $user)) {
                        continue;
                    }

                    $related === $to ? $found[] = [...$path, $name] : $next[] = [$related, [...$path, $name]];
                }
            }

            if ($found !== []) {
                return array_slice($found, 0, self::MAX_ROADS);
            }

            $roads = $next;
        }

        return [];
    }

    /**
     * The relations of a kind to readable kinds, the plainest of each, as name
     * => [related class, whether it gives one record]: the ones worth naming.
     *
     * @param  class-string<Model>  $class
     * @return array<string, array{0: class-string<Model>, 1: bool}>
     */
    public static function plain(string $class): array
    {
        return self::stepsOf($class);
    }

    /**
     * The relations of a kind to readable kinds, the plainest of each: of two
     * relations of the same sort over the same key to the same kind, the one
     * with the fewest conditions.
     *
     * @param  class-string<Model>  $class
     * @return array<string, array{0: class-string<Model>, 1: bool}>
     */
    private static function stepsOf(string $class): array
    {
        if (isset(self::$steps[$class])) {
            return self::$steps[$class];
        }

        $plainest = [];

        foreach (Fields::relationsOf($class) as $name => $relation) {
            $related = $relation->getRelated()::class;

            if (!RecordKinds::isReadable($related)) {
                continue;
            }

            $same = implode('|', [$related, $relation::class, self::keyOf($relation)]);
            $conditions = count($relation->getBaseQuery()->wheres);

            if (!isset($plainest[$same]) || $conditions < $plainest[$same][2]) {
                $plainest[$same] = [$name, [$related, Fields::isToOne($relation)], $conditions];
            }
        }

        $steps = array_column($plainest, 1, 0);
        ksort($steps);

        return self::$steps[$class] = $steps;
    }

    private static function keyOf(Relation $relation): string
    {
        return match (true) {
            $relation instanceof BelongsTo => $relation->getForeignKeyName(),
            $relation instanceof HasOneOrMany => $relation->getForeignKeyName(),
            $relation instanceof BelongsToMany => $relation->getTable() . '.' . $relation->getForeignPivotKeyName(),
            default => '',
        };
    }
}
