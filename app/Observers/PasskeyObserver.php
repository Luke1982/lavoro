<?php

namespace App\Observers;

use App\Models\Central\PasskeyTenantLookup;
use App\Models\Passkey;

/**
 * Keeps track of which customer a passkey belongs to.
 *
 * The list only points at the database; whether the passkey is any good is
 * decided there, by its signature. A stray row lets nobody in. Written on every
 * save, so a passkey whose row went missing -- a restored backup -- is listed
 * again the next time it is used for the second step.
 */
class PasskeyObserver
{
    public function saved(Passkey $passkey): void
    {
        if (!tenancy()->initialized) {
            return;
        }

        PasskeyTenantLookup::on('central')->updateOrCreate(
            ['credential_id' => $passkey->credential_id],
            ['tenant_id' => (string) tenancy()->tenant->getTenantKey()],
        );
    }

    public function deleted(Passkey $passkey): void
    {
        PasskeyTenantLookup::on('central')->where('credential_id', $passkey->credential_id)->delete();
    }
}
