<?php

namespace App\Domain\Assistant\Reading;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A fact about a record that is not a column but is worked out from what hangs
 * off it, the way the screens work it out: a werkbon's planned hours are the
 * hours of every monteur on every appointment, each with their own times and
 * minus their break.
 *
 * A model declares its measures in assistantMeasures(), by name, and from then
 * on the assistant can filter on them, count with them and put them in a
 * spreadsheet, and its tools name them, without a tool being touched. The value
 * is computed by the application's own code, never by a second copy of it in
 * SQL, so the assistant and the screen cannot disagree.
 *
 * A measure counts what its record's own page counts: everything of a record
 * this person may see. A werkbon's hours are all its appointments, as on the
 * werkbon and the project page; where the page narrows what it adds up to what
 * the person may see, as the project page does with its werkbonnen, the measure
 * names those relations in $visible and they are loaded through their kind's
 * visibility.
 */
final class Measure
{
    /**
     * @param  array<int, string>  $with  relations to load first, as for Eloquent's load()
     * @param  Closure(Model): (int|float|null)  $value
     * @param  array<int, string>  $visible  first relations of $with loaded through their kind's visibility
     */
    public function __construct(
        public readonly string $label,
        public readonly string $explanation,
        public readonly array $with,
        private readonly Closure $value,
        public readonly array $visible = [],
        public readonly ?string $permission = null,
    ) {}

    /**
     * The value for each record, keyed by its key.
     *
     * @param  Collection<int, Model>  $records
     * @return array<int|string, int|float|null>
     */
    public function of(Collection $records, User $user): array
    {
        if ($records->isEmpty()) {
            return [];
        }

        $loads = [];

        foreach ($this->visible as $relation_name) {
            $loads[$relation_name] = fn ($relation) => RecordKinds::constrain($relation->getQuery(), $user);
        }

        /** Missing only: two measures of one kind load the same relations once. */
        $records->loadMissing([...$loads, ...$this->with]);

        return $records->mapWithKeys(fn (Model $record) => [$record->getKey() => ($this->value)($record)])->all();
    }

    /**
     * The measures a kind declares, by name.
     *
     * @param  class-string<Model>  $class
     * @return array<string, self>
     */
    public static function forKind(string $class): array
    {
        return method_exists($class, 'assistantMeasures') ? $class::assistantMeasures() : [];
    }
}
