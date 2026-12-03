<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceCheckNominalUpdateRequest;
use App\Models\ServiceCheck;
use Illuminate\Http\RedirectResponse;

/** A keurpunt's nominal value and unit set where its maximum fault is drawn, without the rest of the keurpunt. */
class ServiceCheckNominalController extends Controller
{
    public function __invoke(ServiceCheckNominalUpdateRequest $request, ServiceCheck $servicecheck): RedirectResponse
    {
        $servicecheck->update($request->validated());

        return redirect()->back()->with('success', 'Nominale waarde opgeslagen');
    }
}
