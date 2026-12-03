<?php

namespace App\Domain\Assistant\Reading;

use App\Exceptions\Refusal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A word looked for in every kind this person may read at once.
 *
 * "Is de subsidie al aangevraagd" names a thing, not a kind: the word was in
 * the title of a project mijlpaal, and the assistant searched werkbonnen,
 * projecten, storingen, offertes and contracten one by one, never mijlpalen,
 * then said it was nowhere. Each kind is searched as read_records would with
 * {"text": ...}: the same conditions, scopes and refused fields, so a hit never
 * shows what a count could not.
 */
final class TextSearch
{
    private const PER_KIND = 3;

    private const KINDS_SHOWN = 8;

    public function __construct(private readonly User $user) {}

    /**
     * Per kind how many, and the first few with where they belong.
     *
     * @return array<string, mixed>
     */
    public function everywhere(string $text): array
    {
        $found = [];

        foreach ($this->matching($text) as $class => [$conditions, $query, $count]) {
            $hits = (clone $query)->reorder()->orderByDesc($query->qualifyColumn($query->getModel()->getKeyName()))->limit(self::PER_KIND)->get();

            $found[] = [
                'soort' => RecordKinds::noun($class),
                'aantal' => $count,
                'treffers' => $hits->map(fn (Model $record) => array_filter([
                    'id' => $record->getKey(),
                    'naam' => mb_strimwidth(Conditions::nameOf($record), 0, 80, '…'),
                    'pad' => RecordKinds::page($class, (int) $record->getKey()),
                    'bij' => $this->belongsTo($record),
                ], fn ($value) => $value !== null))->all(),
            ];
        }

        usort($found, fn (array $a, array $b) => $this->rank($a['soort']) <=> $this->rank($b['soort']) ?: $b['aantal'] <=> $a['aantal']);

        return array_filter([
            'gezocht' => implode(' ', Conditions::wordsOf($text)),
            'soorten' => array_slice($found, 0, self::KINDS_SHOWN),
            'ook_in' => array_column(array_slice($found, self::KINDS_SHOWN), 'aantal', 'soort') ?: null,
            'niet_doorzocht' => 'de inhoud van documenten en bestanden',
        ], fn ($value) => $value !== null);
    }

    /**
     * Only how many per kind, leaving one out: told this after a search that
     * found nothing, the model sees where the word is after all.
     *
     * @return array<string, int>
     */
    public function counts(string $text, ?string $except = null): array
    {
        $counts = [];

        foreach ($this->matching($text) as $class => [, , $count]) {
            if ($class !== $except) {
                $counts[RecordKinds::noun($class)] = $count;
            }
        }

        arsort($counts);

        return $counts;
    }

    /** @return \Generator<class-string<Model>, array{0: Conditions, 1: Builder, 2: int}> */
    private function matching(string $text): \Generator
    {
        if (Conditions::wordsOf($text) === []) {
            return;
        }

        foreach (array_keys(RecordKinds::readable()) as $class) {
            if (!RecordKinds::mayRead($class, $this->user) || (new Fields($class, $this->user))->searchable() === []) {
                continue;
            }

            try {
                $conditions = new Conditions($class, $this->user);
                $query = $conditions->query([['text' => $text]]);
                $count = $conditions->count($query);
            } catch (Refusal) {
                continue;
            }

            if ($count > 0) {
                yield $class => [$conditions, $query, $count];
            }
        }
    }

    /**
     * The record a hit hangs off, when it has a page this person may open: a
     * mijlpaal's project, an opmerking's werkbon. Through the same names the
     * timeline uses, and only what the reader may see.
     *
     * @return array<string, mixed>|null
     */
    private function belongsTo(Model $record): ?array
    {
        $fields = new Fields($record::class, $this->user);

        foreach ($fields->nameSources() as $column => [$relation]) {
            $id = $record->getAttribute($column);
            $related = Fields::relationOf($record::class, $relation)?->getRelated();

            if ($id === null || $related === null || !RecordKinds::isReadable($related::class) || RecordKinds::page($related::class, (int) $id) === null) {
                continue;
            }

            $parent = RecordKinds::query($related::class, $this->user)->whereKey($id)->first();

            if ($parent !== null) {
                return ['soort' => RecordKinds::noun($parent::class), 'id' => $parent->getKey(), 'naam' => mb_strimwidth(Conditions::nameOf($parent), 0, 80, '…'), 'pad' => RecordKinds::page($parent::class, (int) $id)];
            }
        }

        return null;
    }

    /** The kinds work hangs off first, in the order the catalogue names them. */
    private function rank(string $noun): int
    {
        $class = RecordKinds::classFor($noun);
        $position = array_search($class, RecordKinds::CONNECTING, true);

        return $position === false ? 100 : $position;
    }
}
