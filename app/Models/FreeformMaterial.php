<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property float $quantity
 * @property string $description
 * @property bool $unforseen
 */
class FreeformMaterial extends Model
{
    protected $fillable = [
        'quantity',
        'description',
        'unforseen',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unforseen' => 'boolean',
    ];

    public function freeformmateriable()
    {
        return $this->morphTo();
    }

    /** What on its werkbon the line was used for, such as a storing; null for the werkbon alone. */
    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * With the right to read vrij materiaal, the lines on a werkbon or a task this
     * person may see.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (!$user?->can('viewAny', self::class)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHasMorph(
            'freeformmateriable',
            [ServiceOrder::class, ServiceOrderTaskInstance::class],
            fn (Builder $owner) => $owner->visibleTo($user)
        );
    }
}
