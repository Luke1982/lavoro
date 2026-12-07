<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Passkeys made before they could log in on their own: their customer goes in
 * the central list, so they work at the login screen too.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenant_id = (string) tenancy()->tenant->getTenantKey();

        DB::table('passkeys')->orderBy('id')->chunk(500, function ($passkeys) use ($tenant_id) {
            DB::connection('central')->table('passkey_tenant_lookups')->insertOrIgnore(
                $passkeys->map(fn ($passkey) => [
                    'credential_id' => $passkey->credential_id,
                    'tenant_id' => $tenant_id,
                    'created_at' => now(),
                ])->all()
            );
        });
    }

    public function down(): void {}
};
