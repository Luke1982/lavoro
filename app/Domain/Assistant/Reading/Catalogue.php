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

        $blocks = [];
        $others = [];

        foreach (RecordKinds::readable() as $class => $noun) {
            $concept = Concept::of($class);

            if ($concept === null) {
                $others[] = $noun;

                continue;
            }

            $blocks[] = self::block($class, $noun, $concept);
        }

        return self::$text = implode("\n\n", $blocks)
            . "\n\nVerder: " . implode(', ', $others) . '.'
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

    /**
     * One kind as a new planner would have it explained: what it is, how you
     * recognise one, the states it can be in, the fields that say when, how
     * much and in what state, and what it belongs to and has. Long texts are
     * left out (they are there; describe names them), and of two
     * relations to the same kind only the plainest is named: openTickets beside
     * tickets is the same road with a filter, and the filter is a where.
     *
     * @param  class-string<Model>  $class
     */
    private static function block(string $class, string $noun, Concept $concept): string
    {
        $model = new $class;
        $casts = $model->getCasts();
        $columns = app(TableColumns::class)->of($model->getConnectionName(), $model->getTable());
        $fields = [];

        foreach (Fields::mapOf($model, 'activity_labels') as $column => $label) {
            $options = self::options($casts[$column] ?? null);
            $type = $columns[$column] ?? null;
            if ($type === null || !in_array($type, ['text', 'mediumtext', 'longtext', 'json'], true)) {
                $fields[] = $column . ' (' . $label . ($options === null ? '' : ': ' . $options) . ')';
            }
        }

        foreach (Measure::forKind($class) as $name => $measure) {
            $fields[] = $name . ' (berekend: ' . $measure->explanation . ')';
        }

        $states = array_map(
            fn (string $name, State $state) => $name . ' (' . $state->explanation . ': ' . $state->choices() . ')',
            array_keys(State::forKind($class)),
            State::forKind($class),
        );

        $belongs = [];
        $has = [];

        foreach (Paths::plain($class) as $name => [$related, $to_one]) {
            $to_one
                ? $belongs[] = $name . ' (' . RecordKinds::noun($related) . ')'
                : $has[] = $name . ' (' . RecordKinds::plural($related) . ')';
        }

        return implode("\n  ", array_filter([
            $noun . ' — ' . $concept->what,
            'Herkennen: ' . $concept->recognised_by,
            $states === [] ? null : 'Toestanden: ' . implode('; ', $states),
            $fields === [] ? null : 'Velden: ' . implode(', ', $fields),
            $belongs === [] ? null : 'Hoort bij: ' . implode(', ', $belongs),
            $has === [] ? null : 'Heeft: ' . implode(', ', $has),
        ]));
    }

    /**
     * Everything one person may read of a kind, for read_records with describe:
     * every field with its label and type (and its values where they are fixed),
     * the states, the measures and every relation.
     *
     * @param  class-string<Model>  $class
     * @return array<string, mixed>
     */
    public static function describeFor(string $class, User $user): array
    {
        $fields = new Fields($class, $user);
        $casts = (new $class)->getCasts();
        $velden = [];

        foreach ($fields->readable() as $column) {
            if ($fields->isMeasure($column) || $fields->isState($column)) {
                continue;
            }

            $options = self::options($casts[$column] ?? null);
            $velden[$column] = $fields->label($column) . ' (' . $fields->type($column) . ($options === null ? '' : ': ' . $options) . ')';
        }

        $relations = [];

        foreach ($fields->relationNames() as $name) {
            $relation = Fields::relationOf($class, $name);
            $relations[$name] = RecordKinds::noun($relation->getRelated()::class) . (Fields::isToOne($relation) ? '' : ' (meer)');
        }

        return array_filter([
            'soort' => RecordKinds::noun($class),
            'wat' => Concept::of($class)?->what,
            'velden' => $velden,
            'toestanden' => array_map(fn (State $state) => $state->explanation . ': ' . $state->choices(), $fields->states()),
            'berekend' => array_map(
                fn (Measure $measure) => $measure->explanation,
                array_filter($fields->measures(), fn (Measure $measure, string $name) => $fields->refusal($name) === null, ARRAY_FILTER_USE_BOTH),
            ),
            'relaties' => $relations,
        ]);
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
