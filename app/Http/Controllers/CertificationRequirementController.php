<?php

namespace App\Http\Controllers;

use App\Actions\Certifications\SyncCertificationRequirementsAction;
use App\Http\Requests\CertificationRequirementsUpdateRequest;
use App\Models\Certification;
use Illuminate\Http\RedirectResponse;

/** Which product types and products ask for a certification on their keuringen. */
class CertificationRequirementController extends Controller
{
    public function update(
        CertificationRequirementsUpdateRequest $request,
        Certification $certification,
        SyncCertificationRequirementsAction $requirements,
    ): RedirectResponse {
        $requirements->handle(
            $certification,
            $request->validated('product_type_ids'),
            $request->validated('product_ids'),
        );

        return back();
    }
}
