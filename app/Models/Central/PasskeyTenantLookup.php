<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;

class PasskeyTenantLookup extends Model
{
    protected $connection = 'central';

    protected $table = 'passkey_tenant_lookups';

    protected $primaryKey = 'credential_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $fillable = ['credential_id', 'tenant_id'];
}
