<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;

/**
 * Whether a field seat and an office seat may carry one permission. The name
 * `admin` stands for the admin role, which grants everything at once.
 */
class SeatPermissionRule extends Model
{
    public const ADMIN = 'admin';

    protected $connection = 'central';

    protected $fillable = ['name', 'label', 'field_allowed', 'office_allowed'];

    protected $casts = [
        'field_allowed' => 'boolean',
        'office_allowed' => 'boolean',
    ];
}
