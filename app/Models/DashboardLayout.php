<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The tiles one person placed on their dashboard, and where.
 *
 * Screen state, not a business record: it raises no signals and has no place on
 * a timeline.
 *
 * @property int $id
 * @property int $user_id
 * @property array<int, array{key: string, x: int, y: int, w: int, h: int}> $tiles
 */
class DashboardLayout extends Model
{
    protected $fillable = [
        'user_id',
        'tiles',
    ];

    protected $casts = [
        'tiles' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
