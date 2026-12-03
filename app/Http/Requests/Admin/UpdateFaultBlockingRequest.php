<?php

namespace App\Http\Requests\Admin;

use App\Domain\Faults\FaultBlocking;
use App\Enums\ServiceJobOutcomes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Whether a reading outside its maximum fault holds outcomes of a keuring back,
 * and which ones. Afkeur is not among the choices: a fault is a reason for it.
 */
class UpdateFaultBlockingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'outcomes' => ['present', 'array'],
            'outcomes.*' => ['string', 'distinct', Rule::in(array_map(fn (ServiceJobOutcomes $outcome) => $outcome->name, FaultBlocking::blockable()))],
        ];
    }

    public function messages(): array
    {
        return [
            'outcomes.*.in' => 'Alleen Goedkeur, Goedkeur na reparatie en Tijdelijke goedkeur kunnen worden tegengehouden.',
        ];
    }
}
