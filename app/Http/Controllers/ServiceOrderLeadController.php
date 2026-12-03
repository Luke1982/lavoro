<?php

namespace App\Http\Controllers;

use App\Actions\ServiceOrders\ChooseServiceOrderLeadAction;
use App\Http\Requests\ServiceOrderLeadUpdateRequest;
use App\Models\ServiceOrder;

class ServiceOrderLeadController extends Controller
{
    public function update(
        ServiceOrderLeadUpdateRequest $request,
        ServiceOrder $serviceorder,
        ChooseServiceOrderLeadAction $choose_lead
    ) {
        $choose_lead->execute($serviceorder, $request->lead());

        return redirect()->back();
    }
}
