<?php

namespace App\Domain\Assistant\Reading;

use App\Domain\Assistant\Actions\Action;
use App\Models\ServiceOrderStage;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * What the system keeps, told to the assistant before every question.
 *
 * Without it the assistant learns what a werkbon has from the answers it gets,
 * and a field no answer happened to show is a field it believes does not exist:
 * it told a planner the system keeps no contact person per werkbon. So every
 * readable kind is described up front, from the code itself: the fields
 * the timeline names, the values a field can take where it has a fixed list,
 * what a record links to, and the measures. Written from the models, it is never
 * out of date, and it is the same for everyone and every day, so it sits in the
 * cached part of the prompt and costs next to nothing after the first question.
 *
 * Who may read which field is not part of it: the read layer still refuses a
 * field somebody may not see.
 *
 * What differs per company, the werkbon phases, goes with each question
 * instead (forCompany).
 */
final class Catalogue
{
    private static ?string $text = null;

    public static function text(): string
    {
        if (self::$text !== null) {
            return self::$text;
        }

        $lines = [];

        foreach (RecordKinds::readable() as $class => $noun) {
            $lines[] = self::describe($class, $noun);
        }

        return self::$text = implode("\n", $lines)
            . "\n\nActies (perform_action), per scherm, met de parameters van de route tussen {}:\n" . Action::overview();
    }

    /**
     * The werkbon phases of this company and what each one means, for whoever may
     * read them: "open", "gepland" and "klaar" are these phases, not words.
     */
    public static function forCompany(User $user): string
    {
        if (!RecordKinds::mayRead(ServiceOrderStage::class, $user)) {
            return '';
        }

        $stages = RecordKinds::query(ServiceOrderStage::class, $user)->orderBy('id')->get();

        if ($stages->isEmpty()) {
            return '';
        }

        $described = $stages->map(function (ServiceOrderStage $stage) {
            $meaning = array_keys(array_filter([
                'in te plannen' => $stage->is_plannable_state,
                'gepland' => $stage->is_planned_state,
                'afgesloten' => $stage->is_closed_state,
                'gefactureerd' => $stage->is_invoiced_state,
            ]));

            return $stage->name . ' (id ' . $stage->id . ($meaning === [] ? '' : ', ' . implode(', ', $meaning)) . ')';
        });

        return 'De fases van werkbonnen bij dit bedrijf: ' . $described->implode('; ') . '.';
    }

    /** @param  class-string<Model>  $class */
    private static function describe(string $class, string $noun): string
    {
        $casts = (new $class)->getCasts();
        $fields = [];

        foreach (Fields::mapOf(new $class, 'activity_labels') as $column => $label) {
            $options = self::options($casts[$column] ?? null);
            $fields[] = $column . ' (' . $label . ($options === null ? '' : ': ' . $options) . ')';
        }

        $relations = [];

        foreach (Fields::relationsOf($class) as $name => $relation) {
            if (RecordKinds::isReadable($relation->getRelated()::class)) {
                $relations[] = $name . ' → ' . RecordKinds::noun($relation->getRelated()::class) . (Fields::isToOne($relation) ? '' : ' (meer)');
            }
        }

        $measures = array_map(
            fn (string $name, Measure $measure) => $name . ' (' . $measure->explanation . ')',
            array_keys(Measure::forKind($class)),
            Measure::forKind($class),
        );

        return '- ' . $noun . ': ' . ($fields === [] ? 'velden zoals in de tabel' : implode(', ', $fields))
            . ($relations === [] ? '' : '. Relaties: ' . implode(', ', $relations))
            . ($measures === [] ? '' : '. Berekend: ' . implode(', ', $measures))
            . '.';
    }

    /** The values of a field cast to an enum, as people see them. */
    private static function options(mixed $cast): ?string
    {
        if (!is_string($cast) || !enum_exists($cast) || !is_subclass_of($cast, BackedEnum::class)) {
            return null;
        }

        return implode(' | ', array_map(fn (BackedEnum $case) => $case->value, $cast::cases()));
    }
}
