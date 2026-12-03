<?php

namespace App\Http\Requests\Faults;

use App\Models\FaultSet;
use Illuminate\Foundation\Http\FormRequest;

/** The fault sets and their canvases: whoever may read keurpunten may look. */
class FaultSetReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', FaultSet::class);
    }

    public function rules(): array
    {
        return [];
    }
}
