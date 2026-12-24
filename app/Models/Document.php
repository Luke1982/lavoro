<?php

namespace App\Models;

use App\Models\Traits\HangsOffARecord;
use App\Models\Traits\Shareable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class Document extends Model
{
    use HangsOffARecord, HasFactory, Shareable;

    /**
     * The records the document upload files a document on. An upload names its
     * record by class, and the controller builds that class: anything not on
     * this list must never get that far.
     */
    public const UPLOADABLE_TO = [
        MaintenanceContract::class,
        Product::class,
        Project::class,
        Quote::class,
        ServiceOrder::class,
        Ticket::class,
    ];

    /**
     * The records a document hangs off and is read on: also a standard e-mail,
     * whose attachments come with its own form, which holds them to what an
     * e-mail can carry.
     */
    public const ATTACHABLE_TO = [...self::UPLOADABLE_TO, StandardEmail::class];

    /** Where Standaard bijlagen kept its files while they were a list of their own. */
    private const STANDARD_ATTACHMENTS_FOLDER = 'uploaded/standardattachments/';

    protected $fillable = [
        'name',
        'path',
        'size',
        'title',
        'document_category_id',
        'user_id',
    ];

    protected $casts = [
        'size' => 'integer',
    ];

    /**
     * What a record page loads to show its documents: only the ones this person
     * may open (scopeVisibleTo), so a name the screen would hide is never sent.
     */
    public static function relationsForPage(string $relation, User $user): array
    {
        return [
            $relation => fn ($query) => $query->visibleTo($user)->withExists('shares as is_shared'),
            $relation . '.category',
            $relation . '.user:id,name',
        ];
    }

    /**
     * A loose standard attachment is on no record, so the rule for records shows
     * it to nobody. Whoever reads standard e-mails reads it, as they do one that
     * is on an e-mail.
     */
    protected static function alsoVisibleTo(EloquentBuilder $query, User $user): void
    {
        if ($user->can('viewAny', StandardEmail::class)) {
            $query->orWhere(fn (EloquentBuilder $loose) => $loose->looseStandardAttachments());
        }
    }

    /** A document shared from a project is read on its werkbonnen too. */
    protected static function alsoSharedTo(EloquentBuilder $query, User $user): void
    {
        self::orSharedOntoVisibleWerkbonnen($query, $user);
    }

    /**
     * The files of standard e-mails: on one, or loose. What Standaard bijlagen
     * lists, and what a standard e-mail can be given.
     */
    public function scopeOfStandardEmails(EloquentBuilder $query): EloquentBuilder
    {
        return $query->where(fn (EloquentBuilder $documents) => $documents
            ->whereHas('standardEmails')
            ->orWhere(fn (EloquentBuilder $loose) => $loose->looseStandardAttachments()));
    }

    /**
     * Files from when Standaard bijlagen was a list of its own that are on no
     * record. Each stays until it is picked for a standard e-mail or deleted;
     * nothing makes a new one.
     */
    public function scopeLooseStandardAttachments(EloquentBuilder $query): EloquentBuilder
    {
        return $query->where('documents.path', 'like', self::STANDARD_ATTACHMENTS_FOLDER . '%')
            ->whereNotExists(fn ($links) => $links
                ->from('documentables')
                ->whereColumn('documentables.document_id', 'documents.id'));
    }

    /** What a person calls it: its title, or the file name when it has none. */
    public function displayName(): string
    {
        return $this->title ?: $this->name;
    }

    public function category()
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function maintenanceContracts(): MorphToMany
    {
        return $this->hangsOff(MaintenanceContract::class);
    }

    public function products(): MorphToMany
    {
        return $this->hangsOff(Product::class);
    }

    public function projects(): MorphToMany
    {
        return $this->hangsOff(Project::class);
    }

    public function quotes(): MorphToMany
    {
        return $this->hangsOff(Quote::class);
    }

    public function serviceOrders(): MorphToMany
    {
        return $this->hangsOff(ServiceOrder::class);
    }

    /** The standard e-mails it goes along with: one file can be on several. */
    public function standardEmails(): MorphToMany
    {
        return $this->hangsOff(StandardEmail::class);
    }

    public function tickets(): MorphToMany
    {
        return $this->hangsOff(Ticket::class);
    }
}
