<?php

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\UpdateSeatPermissionRuleRequest;
use App\Models\Central\SeatPermissionRule;

/**
 * Per permission, whether a field seat and an office seat may carry it. One
 * list for every customer: a field seat is cheaper, and what makes it cheaper
 * must not be something the customer can switch off.
 */
class SeatPermissionController extends Controller
{
    public function index()
    {
        return inertia('Landlord/SeatPermissionsPage', [
            'rules' => SeatPermissionRule::on('central')->orderBy('name')
                ->get(['id', 'name', 'label', 'field_allowed', 'office_allowed']),
        ]);
    }

    public function update(UpdateSeatPermissionRuleRequest $request, int $id)
    {
        SeatPermissionRule::on('central')->findOrFail($id)->update($request->validated());

        return back()->with('status', 'Recht bijgewerkt.');
    }
}
