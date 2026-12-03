<?php

namespace App\Http\Requests\Faults;

use App\Models\FaultSet;

/**
 * The canvas as it is being drawn, with readings to try it on, judged the way a
 * real keuring is: whoever may read keurpunten may try. Nothing is stored.
 */
class FaultTrialRequest extends FaultCanvasUpdateRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', FaultSet::class);
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'readings' => ['nullable', 'array'],
            'readings.*' => ['nullable', 'string', 'max:30'],
        ];
    }
}
