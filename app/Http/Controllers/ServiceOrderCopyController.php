<?php

namespace App\Http\Controllers;

use App\Actions\ServiceOrders\CopyServiceOrderAction;
use App\Http\Requests\ServiceOrderCopyRequest;
use App\Models\ServiceOrder;

class ServiceOrderCopyController extends Controller
{
    /**
     * Opens the new werkbon, or, when that was asked, the planner with the new werkbon
     * ready to drag in: if it is one the planner offers.
     */
    public function __invoke(ServiceOrderCopyRequest $request, ServiceOrder $serviceorder, CopyServiceOrderAction $copy)
    {
        $new_order = $copy->execute($serviceorder, $request->user(), $request->boolean('cancel_open_tasks'));
        $message = 'Werkbon ' . $new_order->number . ' gemaakt als kopie van ' . $serviceorder->number . '.';

        $plannable = ServiceOrder::awaitingPlanning()->whereKey($new_order->id)->exists();

        if ($request->boolean('plan') && $plannable && $request->user()->can('plan', $new_order)) {
            return redirect()->route('planner.index', ['highlightserviceorder' => $new_order->id])->with('success', $message);
        }

        return redirect()->route('serviceorders.show', $new_order)->with('success', $message);
    }
}
