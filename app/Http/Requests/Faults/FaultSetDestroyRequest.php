<?php

namespace App\Http\Requests\Faults;

use App\Models\FaultSet;
use Illuminate\Foundation\Http\FormRequest;

/** Removing a fault set asks for removing keurpunten. */
class FaultSetDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('delete', FaultSet::class);
    }

    public function rules(): array
    {
        return [];
    }
}
