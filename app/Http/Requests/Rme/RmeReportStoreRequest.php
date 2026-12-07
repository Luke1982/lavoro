<?php

namespace App\Http\Requests\Rme;

/**
 * An answer from RME fetched from WEBREB by hand, for when Lavoro cannot fetch it
 * itself.
 */
class RmeReportStoreRequest extends RmeManageRequest
{
    public function rules(): array
    {
        return [
            'report' => ['required', 'file', 'max:5120'],
        ];
    }

    public function attributes(): array
    {
        return ['report' => 'verslag'];
    }
}
