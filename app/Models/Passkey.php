<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A key pair made on someone's phone or computer, unlocked there by a
 * fingerprint, a face or the device's PIN. Only the public half is here, as the
 * credential record the WebAuthn library wrote; the private half never leaves
 * the device.
 */
class Passkey extends Model
{
    protected $fillable = [
        'name',
        'credential_id',
        'credential',
        'last_used_at',
    ];

    protected $hidden = [
        'credential',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
