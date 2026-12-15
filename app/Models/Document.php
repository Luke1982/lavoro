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
     * The records a document can be filed on. An upload names its record by
     * class, and the controller builds that class: anything not on this list
     * must never get that far.
     */
    public const ATTACHABLE_TO = [
        MaintenanceContract::class,
        Product::class,
        Project::class,
        Quote::class,
        ServiceOrder::class,
        Ticket::class,
    ];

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

    /** A document shared from a project is read on its werkbonnen too. */
    protected static function alsoSharedTo(EloquentBuilder $query, User $user): void
    {
        self::orSharedOntoVisibleWerkbonnen($query, $user);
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

    public function tickets(): MorphToMany
    {
        return $this->hangsOff(Ticket::class);
    }
}
