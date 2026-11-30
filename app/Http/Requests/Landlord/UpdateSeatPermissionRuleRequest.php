<?php

namespace App\Http\Requests\Landlord;

/**
 * Whether a field seat and an office seat may carry one permission.
 */
class UpdateSeatPermissionRuleRequest extends LandlordRequest
{
    public function rules(): array
    {
        return [
            'field_allowed' => 'required|boolean',
            'office_allowed' => 'required|boolean',
        ];
    }
}
