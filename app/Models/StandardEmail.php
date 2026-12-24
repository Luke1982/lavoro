<?php

namespace App\Models;

use App\Actions\Documents\RemoveDocumentAction;
use App\Domain\Signals\Settings\StandardEmailAttachmentsChanged;
use App\Domain\Signals\Settings\StandardEmailTriggersChanged;
use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\NameListChange;
use App\Enums\EventTrigger;
use App\Enums\StandardEmailTriggerType;
use App\Models\Traits\HasActivities;
use App\Models\Traits\RecordsHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class StandardEmail extends Model
{
    use HasActivities;
    use RecordsHistory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'subject',
        'body',
    ];

    protected array $activity_labels = [
        'name' => 'Naam',
        'subject' => 'Onderwerp',
        'body' => 'Tekst',
    ];

    protected array $activity_html = [
        'body',
    ];

    /**
     * A deleted e-mail lets go of its attachments as if they were taken off one by
     * one: one that no other standard e-mail carries goes with its file. No screen
     * could show it or delete it any more, and it would still use up storage.
     */
    protected static function booted(): void
    {
        static::deleting(fn (StandardEmail $standard_email) => $standard_email->syncDocuments([]));
    }

    public function triggers(): HasMany
    {
        return $this->hasMany(StandardEmailTrigger::class);
    }

    /** The files that go along with it: documents, which other standard e-mails can carry as well. */
    public function documents(): MorphToMany
    {
        return $this->morphToMany(Document::class, 'documentable')->withTimestamps();
    }

    /**
     * Every file of standard e-mails this person may see, loose ones included
     * (Document::scopeOfStandardEmails), by the name they see it under: what the
     * form offers to pick and what Standaard bijlagen lists.
     */
    public static function attachmentsVisibleTo(User $user): Builder
    {
        return Document::visibleTo($user)
            ->ofStandardEmails()
            ->orderByRaw("coalesce(nullif(documents.title, ''), documents.name)");
    }

    /**
     * Replaces the moments this e-mail goes out on and says which came and went,
     * by what they are called on the screen: "Afspraak aangemaakt (automatisch
     * versturen)".
     *
     * @param  array<int, array{trigger: string, trigger_type: string}>  $triggers
     */
    public function replaceTriggers(array $triggers): void
    {
        $before = $this->describedTriggers();

        $this->triggers()->delete();
        $this->triggers()->createMany($triggers);

        $change = new NameListChange($before, $this->describedTriggers());

        if (!$change->isEmpty()) {
            Signals::dispatch(new StandardEmailTriggersChanged($this, $change));
        }
    }

    /**
     * Gives the e-mail exactly these attachments and says which came and went.
     * One taken off that no other record carries is deleted with its file: a
     * document lives on a record, and nothing would show it any more.
     *
     * @param  array<int, int|string>  $document_ids
     */
    public function syncDocuments(array $document_ids): void
    {
        $deleted = $this->soleAttachmentsExcept($document_ids);
        $names = fn () => $this->documents()->get(['documents.id', 'documents.name', 'documents.title'])
            ->mapWithKeys(fn (Document $document) => [$document->id => $document->displayName()])
            ->all();
        $before = $names();

        $this->documents()->sync($document_ids);

        $change = new NameListChange($before, $names());

        if (!$change->isEmpty()) {
            Signals::dispatch(new StandardEmailAttachmentsChanged($this, $change));
        }

        $remove = app(RemoveDocumentAction::class);
        $deleted->each(fn (Document $document) => $remove->execute($document, $this));
    }

    /**
     * Whether this person may take its attachments off but these: one that no
     * other record carries is deleted with its file, which asks the right to
     * delete documents.
     *
     * @param  array<int, int|string>  $kept_ids
     */
    public function mayLetGoOfAttachments(User $user, array $kept_ids): bool
    {
        return $this->soleAttachmentsExcept($kept_ids)->every(fn (Document $document) => $user->can('delete', $document));
    }

    /**
     * Its attachments that no other record carries, but these: the ones that go
     * with their file when it lets go of them.
     *
     * @param  array<int, int|string>  $kept_ids
     * @return Collection<int, Document>
     */
    private function soleAttachmentsExcept(array $kept_ids): Collection
    {
        return $this->documents()->whereKeyNot($kept_ids)->get()
            ->filter(fn (Document $document) => $document->hangsOffOnly($this))
            ->values();
    }

    /**
     * Keyed by what the trigger is rather than by its row: the rows are thrown
     * away and made again on every save, so their ids say nothing.
     *
     * @return array<string, string>
     */
    private function describedTriggers(): array
    {
        return $this->triggers()->get()
            ->mapWithKeys(fn (StandardEmailTrigger $trigger) => [
                $trigger->trigger . ':' . $trigger->trigger_type => self::describeTrigger($trigger),
            ])
            ->all();
    }

    private static function describeTrigger(StandardEmailTrigger $trigger): string
    {
        $moment = collect(EventTrigger::cases())->firstWhere('name', $trigger->trigger)?->value ?? $trigger->trigger;
        $way = collect(StandardEmailTriggerType::cases())->firstWhere('name', $trigger->trigger_type)?->value
            ?? $trigger->trigger_type;

        return $moment . ' (' . mb_strtolower($way) . ')';
    }
}
