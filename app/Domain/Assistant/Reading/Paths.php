<?php

namespace App\Domain\Assistant\Reading;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;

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

    /** @var array<string, array<string, array{0: class-string<Model>, 1: bool}>> */
    private static array $steps = [];

    /**
     * The shortest roads from one kind to another, as lists of relation names.
     *
     * @param  class-string<Model>  $from
     * @param  class-string<Model>  $to
     * @return array<int, array<int, string>>
     */
    public static function between(string $from, string $to, User $user): array
    {
        $roads = [[$from, [], false, [$from]]];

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

            if ($found !== []) {
                return array_slice($found, 0, self::MAX_ROADS);
            }

            $roads = $next;
        }

        return [];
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
