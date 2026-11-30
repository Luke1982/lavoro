<?php

namespace App\Mail\Concerns;

use App\Models\Company;

/** A mail that closes with the name of the company sending it, not the name of the app. */
trait SignedByTheCompany
{
    /** @return array{company_name: string} */
    protected function signature(): array
    {
        return ['company_name' => Company::main()?->name ?? config('app.name')];
    }
}
