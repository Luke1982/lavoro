<?php

namespace App\Http\Requests\Rme;

use App\Domain\Rme\Gateways;
use App\Enums\ServiceJobOutcomes;
use App\Models\Rme\RmeSetting;
use Illuminate\Validation\Rule;

/**
 * @property string $gateway
 * @property string $environment
 * @property array<int, string> $trigger_outcomes
 */
class RmeSettingUpdateRequest extends RmeManageRequest
{
    public function rules(): array
    {
        return [
            'gateway' => ['required', Rule::in(Gateways::keys())],
            'environment' => ['required', Rule::in(array_keys(RmeSetting::ENVIRONMENTS))],
            'trigger_outcomes' => ['present', 'array'],
            'trigger_outcomes.*' => [Rule::in([
                ServiceJobOutcomes::goedkeur->value,
                ServiceJobOutcomes::reparatie->value,
                ServiceJobOutcomes::tijdelijk_goedkeur->value,
            ])],
        ];
    }

    public function messages(): array
    {
        return ['trigger_outcomes.*.in' => 'Alleen een goedkeuring kan naar RME.'];
    }
}
