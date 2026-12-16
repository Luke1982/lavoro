<?php

namespace App\Http\Controllers;

use App\Actions\ServiceOrders\AddServiceJobsAction;
use App\Domain\Signals\Signals;
use App\Http\Requests\ServiceOrderServiceJobStoreRequest;
use App\Models\ServiceOrder;

/**
 * Keuringen for several machines of the werkbon's customer in one go: the ones
 * picked on the werkbon, every active one, or those at one location.
 */
class ServiceOrderServiceJobController extends Controller
{
    public function store(
        ServiceOrderServiceJobStoreRequest $request,
        ServiceOrder $serviceorder,
        AddServiceJobsAction $add,
    ) {
        $asset_ids = $request->validated('asset_ids');

        ['jobs' => $jobs, 'parts' => $parts] = Signals::asBatch(fn () => $asset_ids
            ? $add->forChosenMachines($serviceorder, $asset_ids)
            : $add->forCustomerMachines($serviceorder, $request->integer('location_id') ?: null));

        $message = $jobs->count() === 1 ? '1 keuring aangemaakt.' : $jobs->count() . ' keuringen aangemaakt.';

        if ($parts !== []) {
            $message .= ' Plus ' . count($parts) . ' voor onderdelen.';
        }

        return redirect()->back()->with('success', $message);
    }
}
