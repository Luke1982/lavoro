<?php

namespace App\Domain\Assistant\Reading;

use App\Domain\ModuleFields\ModuleBlocks;
use App\Domain\Planning\Clock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * One record, as this person may read it.
 *
 * Only when the policy's view allows it, and found through the kind's own
 * visibility scope as well, so a record outside someone's share is "not found"
 * rather than "not allowed" and its existence is not given away either.
 *
 * The fields are the table's own columns minus what Fields keeps back (hidden,
 * encrypted, or gated by a permission this person lacks), with each foreign key
 * named through $activity_relations where the record it points at is visible.
 */
final class RecordReader
{
    private const LONGEST_TEXT = 1500;

    /** A text in a list of search results: enough to recognise it, the record itself has the rest. */
    private const LONGEST_IN_A_LIST = 300;

    /**
     * @param  class-string<Model>  $class
     * @return array<string, mixed>|null
     */
    public function read(string $class, int $id, User $user): ?array
    {
        if (!RecordKinds::mayRead($class, $user)) {
            return null;
        }

        $record = RecordKinds::query($class, $user)->whereKey($id)->first();

        if ($record === null || !$this->mayView($user, $record)) {
            return null;
        }

        $fields = new Fields($class, $user);
        $readable = $fields->readable();

        $record->makeVisible($fields->unlockedHidden())->setAppends([]);
        $values = array_intersect_key($record->attributesToArray(), array_flip($readable));

        foreach ($values as $column => $value) {
            $values[$column] = $this->shown($fields, $column, $record, $value);
        }

        foreach ($fields->measures() as $name => $measure) {
            if ($fields->refusal($name) === null) {
                $values[$name] = $measure->of($record->newCollection([$record]), $user)[$record->getKey()] ?? null;
            }
        }

        foreach ($fields->states() as $name => $state) {
            if (!isset($values[$name])) {
                $values[$name] = $state->of($record->newCollection([$record]))[$record->getKey()] ?? null;
            }
        }

        $names = (new Conditions($class, $user))->namesOf($values);

        $result = [
            'soort' => RecordKinds::noun($class),
            'velden' => $values,
        ];

        if ($names !== []) {
            $result['namen'] = $names;
        }

        if ($page = RecordKinds::page($class, $id)) {
            $result['link'] = $page;
        }

        if ($modules = $this->moduleBlocks($record, $user)) {
            $result['module'] = $modules;
        }

        return $result;
    }

    /**
     * Search results with everything else this person may read on each record.
     *
     * A search tool shapes its rows for the question it answers, and a row that
     * leaves a field out reads to the model as "the system does not keep that":
     * asked for the werkbonnen of a contact person, it told a planner werkbonnen
     * have no contact person, because the search never showed one. So every row
     * gets `velden`: each readable column that has a value and is not in the row
     * already, a foreign key with the name of the record it points at under the
     * relation's name, long texts cut short. Measures are not worked out here;
     * they are a where or a read away.
     *
     * @param  array<int, mixed>  $rows  in the order of $records
     * @param  Collection<int, Model>  $records
     * @return array<int, mixed>
     */
    public function alongside(array $rows, Collection $records, User $user): array
    {
        $records = $records->values();
        $class = $records->first() === null ? null : $records->first()::class;

        if ($class === null || !RecordKinds::mayRead($class, $user)) {
            return $rows;
        }

        $fields = new Fields($class, $user);
        $readable = array_flip(array_filter($fields->readable(), fn (string $column) => !$fields->isMeasure($column) && !$fields->isState($column)));

        /** "project_id: 2" beside a werkbon told a planner without projects that there was one, and which. */
        foreach ($fields->nameSources() as $column => [$relation]) {
            $found = Fields::relationOf($class, $relation);

            if ($found !== null && !RecordKinds::mayRead($found->getRelated()::class, $user)) {
                unset($readable[$column]);
            }
        }
        $full = RecordKinds::query($class, $user)->whereKey($records->map->getKey()->all())->get()->keyBy(fn (Model $record) => $record->getKey());
        $conditions = new Conditions($class, $user);
        $names = [];

        foreach ($fields->nameSources() as $column => [$relation]) {
            $ids = isset($readable[$column]) ? $full->pluck($column)->filter(fn ($id) => $id !== null && $id !== '')->unique()->values()->all() : [];

            if ($ids !== []) {
                $names[$column] = [$relation, $conditions->namesFor($column, $ids, pointed_at: true)];
            }
        }

        /**
         * The states as well, as a read by id gives them: a row said only
         * status Gepland, and an afspraak of three weeks ago that went ahead
         * was taken for one that never happened.
         */
        $states = array_map(fn (State $state) => $state->of($full), $fields->states());

        foreach ($rows as $index => $row) {
            $record = $full->get($records[$index]?->getKey());

            if ($record === null || !is_array($row)) {
                continue;
            }

            $record->makeVisible($fields->unlockedHidden())->setAppends([]);
            $values = [];

            foreach (array_intersect_key($record->attributesToArray(), $readable) as $column => $value) {
                $value = $this->shown($fields, $column, $record, $value, self::LONGEST_IN_A_LIST);

                if ($value === null || $value === '') {
                    continue;
                }

                $values[$column] = $value;

                if (is_scalar($value) && isset($names[$column][1][$value])) {
                    $values[$names[$column][0]] = $names[$column][1][$value];
                }
            }

            unset($values[$record->getKeyName()]);
            $rows[$index]['velden'] = array_diff_key($values, $row);

            /** Beside the status, not among the velden: "geweest" under velden was passed over for a status Gepland. */
            foreach ($states as $name => $values_of) {
                if (isset($values_of[$record->getKey()]) && !array_key_exists($name, $row)) {
                    $rows[$index][$name] = $values_of[$record->getKey()];
                }
            }
        }

        return $rows;
    }

    /**
     * Where the kind has a visibility scope, the record was found through it, and
     * that scope selects exactly the records view allows (the rule of the read
     * layer, held by ReadLayerLeakTest): asking view would run it a second time.
     * Without a scope, the policy's view where it has one; without that, viewAny
     * is the whole rule and was already asked.
     */
    private function mayView(User $user, Model $record): bool
    {
        if (RecordKinds::hasVisibilityScope($record::class)) {
            return true;
        }

        $policy = Gate::getPolicyFor($record);

        return $policy === null || !method_exists($policy, 'view') || $user->can('view', $record) || RecordKinds::namesOnly($record::class, $user);
    }

    /**
     * What a branch module adds to this record's page (the RME block on a klant),
     * exactly as the page shows it to this person: the same blocks, the same fields,
     * the same check. Saved through perform_action module-fields.update with the
     * block and the record's id.
     *
     * @return array<string, array<string, mixed>>
     */
    private function moduleBlocks(Model $record, User $user): array
    {
        $blocks = [];

        foreach (ModuleBlocks::for($record, $user) as $block) {
            $blocks[$block['title']] = [
                'blok' => $block['key'],
                'mag_wijzigen' => $block['editable'],
                'velden' => collect($block['fields'])->mapWithKeys(fn (array $field) => [
                    $field['key'] => ['label' => $field['label'], 'waarde' => $field['value']],
                ])->all(),
            ];
        }

        return $blocks;
    }

    private function shown(Fields $fields, string $column, Model $record, mixed $value, int $longest = self::LONGEST_TEXT): mixed
    {
        if ($fields->type($column) === 'moment' && $record->getRawOriginal($column) !== null) {
            return Clock::toLocal($record->getRawOriginal($column))->toDateTimeString();
        }

        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $value = Fields::withoutFileData($value);

        if (is_string($value) && mb_strlen($value) > $longest) {
            return mb_substr($value, 0, $longest) . '…';
        }

        return $value;
    }
}
