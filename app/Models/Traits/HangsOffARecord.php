<?php

namespace App\Models\Traits;

use App\Domain\Assistant\Reading\RecordKinds;
use App\Models\Event;
use App\Models\ServiceCheckInstance;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\AttachableType;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * For an attachment that hangs off one record through a morph pivot of its own:
 * an Image through imageables.imageable_*, a Document through
 * documentables.documentable_*, a Remark through remarkables.remarkable_*. The
 * record is read from that link, never from whatever record a client says it is
 * looking at.
 *
 * The class lists the records it can hang off in ATTACHABLE_TO. A request names
 * its record by class and the controller builds that class, so nothing outside
 * that list may get that far.
 *
 * @mixin Model
 */
trait HangsOffARecord
{
    /** The record type a request names, if this can hang off it; the pages send it with a leading backslash. */
    public static function attachableType(mixed $type): ?string
    {
        return AttachableType::resolve($type, static::ATTACHABLE_TO);
    }

    /**
     * The ones this person may read: with the right to read this kind at all
     * (for photos everyone), and hanging off a record they may read (see
     * readableRecordsOf). One with more than one link counts when any of them
     * does. Also the ones read elsewhere (alsoVisibleTo) and shared onto a
     * record this person may read (alsoSharedTo).
     */
    public function scopeVisibleTo(EloquentBuilder $query, ?User $user): EloquentBuilder
    {
        return $this->whereReadable($query, $user, with_shares: true);
    }

    /**
     * The ones this person may read other than through a share (alsoSharedTo):
     * what changing or removing one asks, so what a project shares onto its
     * werkbonnen stays the project's to change.
     */
    public function scopeVisibleWithoutShares(EloquentBuilder $query, ?User $user): EloquentBuilder
    {
        return $this->whereReadable($query, $user, with_shares: false);
    }

    private function whereReadable(EloquentBuilder $query, ?User $user, bool $with_shares): EloquentBuilder
    {
        if (!$user || $user->cannot('viewAny', static::class)) {
            return $query->whereRaw('1 = 0');
        }

        $readable = array_filter(static::ATTACHABLE_TO, fn (string $class) => static::mayReadRecordsOf($class, $user));

        if ($readable === []) {
            return $query->whereRaw('1 = 0');
        }

        $morph = static::attachmentMorph();
        $pivot = $morph . 's';

        return $query->where(function (EloquentBuilder $query) use ($readable, $user, $morph, $pivot, $with_shares) {
            foreach ($readable as $class) {
                $record = new $class;

                $query->orWhereExists(fn (Builder $links) => $links->from($pivot)
                    ->whereColumn($pivot . '.' . $this->getForeignKey(), $this->getQualifiedKeyName())
                    ->where($pivot . '.' . $morph . '_type', $record->getMorphClass())
                    ->when(
                        RecordKinds::hasVisibilityScope($class),
                        fn (Builder $links) => $links->whereIn(
                            $pivot . '.' . $morph . '_id',
                            static::readableRecordsOf($class, $user)->select($record->getQualifiedKeyName())
                        )
                    ));
            }

            static::alsoVisibleTo($query, $user);

            if ($with_shares) {
                static::alsoSharedTo($query, $user);
            }
        });
    }

    /**
     * The records of this class that what hangs off them may be read on: the ones
     * this person may open. A kind with its own visibleTo() is decided by it alone,
     * also for whoever opens a record without the kind's viewAny (planned for a
     * werkbon); any other kind by viewAny. The same rule scopeVisibleTo() applies
     * per link, for whoever starts from the record instead.
     *
     * @param  class-string<Model>  $class
     */
    public static function readableRecordsOf(string $class, User $user): EloquentBuilder
    {
        if (!static::mayReadRecordsOf($class, $user)) {
            return $class::query()->whereRaw('1 = 0');
        }

        return RecordKinds::hasVisibilityScope($class) ? $class::visibleTo($user) : $class::query();
    }

    /** @param  class-string<Model>  $class */
    private static function mayReadRecordsOf(string $class, User $user): bool
    {
        return RecordKinds::hasVisibilityScope($class) || $user->can('viewAny', $class);
    }

    /**
     * Where this kind can be read other than on the record it hangs off, as further
     * orWhere()s on the query: a photo taken on an appointment shows on its werkbon.
     */
    protected static function alsoVisibleTo(EloquentBuilder $query, User $user): void {}

    /**
     * Where this kind is shared onto and read, but not changed, as further
     * orWhere()s on the query: a project's photos and documents on its werkbonnen (Shareable).
     */
    protected static function alsoSharedTo(EloquentBuilder $query, User $user): void {}

    /**
     * Whether this person may put one of these on this record: whoever may see it,
     * on an appointment whoever may see it and give feedback on it, on a storing
     * whoever may also open its page, and on a keurpunt only whoever may fill in
     * its keuring -- one they may only read stays as it is.
     */
    public static function mayPlaceOn(User $user, Model $record): bool
    {
        return match (true) {
            $record instanceof Event => $user->can('provideFeedback', $record) && $user->can('view', $record),
            $record instanceof ServiceCheckInstance => $record->serviceJob !== null && $user->can('update', $record->serviceJob),
            $record instanceof Ticket => $user->can('view', $record) && $user->can('viewPage', $record),
            default => $user->can('view', $record),
        };
    }

    /**
     * Whether this person may change or take away this one where it hangs: not on
     * a keurpunt of a keuring they may only read, whatever their rights on photos
     * or remarks, by the same rule as putting one there (mayPlaceOn).
     */
    public function keurpuntenAllowChangesBy(User $user): bool
    {
        $morph = $this->attachmentMorph();
        $keurpunt_ids = $this->attachmentLinks()
            ->where($morph . '_type', (new ServiceCheckInstance)->getMorphClass())
            ->pluck($morph . '_id');

        return ServiceCheckInstance::with('serviceJob')
            ->whereKey($keurpunt_ids)
            ->get()
            ->every(fn (ServiceCheckInstance $keurpunt) => static::mayPlaceOn($user, $keurpunt));
    }

    public function isAttachedTo(string $record_class, int $record_id): bool
    {
        $morph = $this->attachmentMorph();

        return $this->attachmentLinks()
            ->where($morph . '_type', (new $record_class)->getMorphClass())
            ->where($morph . '_id', $record_id)
            ->exists();
    }

    /** The record this hangs off, if it still exists. */
    public function attachedRecord(): ?Model
    {
        $link = $this->attachmentLinks()->first();

        return $link ? $this->recordOf($link) : null;
    }

    /**
     * Every record this hangs off that still exists. A document on a standard
     * e-mail can be on other standard e-mails as well, and what happens to it
     * is told on each of them.
     *
     * @return array<int, Model>
     */
    public function attachedRecords(): array
    {
        return $this->attachmentLinks()->get()
            ->map(fn (object $link) => $this->recordOf($link))
            ->filter()
            ->values()
            ->all();
    }

    /** Whether no record but this one holds it: letting go of it leaves it on nothing, and nothing shows it then. */
    public function hangsOffOnly(Model $record): bool
    {
        $morph = $this->attachmentMorph();

        return !$this->attachmentLinks()
            ->where(fn (Builder $links) => $links
                ->where($morph . '_type', '!=', $record->getMorphClass())
                ->orWhere($morph . '_id', '!=', $record->getKey()))
            ->exists();
    }

    /**
     * The records of one kind this hangs off. Each model names them as
     * relations of its own, so a question can start at the attachment: the
     * opmerkingen on werkbon 12, the foto's per klant. With only their author
     * to follow, they could be counted and never placed.
     *
     * @param  class-string<Model>  $class
     */
    protected function hangsOff(string $class): MorphToMany
    {
        return $this->morphedByMany($class, static::attachmentMorph());
    }

    /** The morph name of the pivot, which is also the table's name without its "s". */
    public static function attachmentMorph(): string
    {
        return Str::snake(class_basename(static::class)) . 'able';
    }

    private function attachmentLinks(): Builder
    {
        return DB::table($this->attachmentMorph() . 's')->where($this->getForeignKey(), $this->getKey());
    }

    /** The record one row of the pivot points at, if it still exists. */
    private function recordOf(object $link): ?Model
    {
        $morph = $this->attachmentMorph();
        $model_class = ltrim((string) $link->{$morph . '_type'}, '\\');

        return is_subclass_of($model_class, Model::class) ? $model_class::find($link->{$morph . '_id'}) : null;
    }
}
