<?php

namespace App\Http\Requests\Faults;

use App\Domain\Faults\FaultNumber;
use App\Enums\FaultCombine;
use App\Enums\FaultRuleKinds;
use App\Models\FaultSet;
use App\Models\ServiceCheck;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The whole canvas of a fault set, as the editor sends it: groups by
 * the editor's keys, keurpunten by service check id, and comparisons between
 * two loose keurpunten or two groups. Saving it is editing keurpunten.
 */
class FaultCanvasUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', FaultSet::class);
    }

    public function rules(): array
    {
        return [
            'groups' => ['present', 'array', 'max:100'],
            'groups.*.key' => ['required', 'string', 'max:40', 'distinct'],
            'groups.*.name' => ['required', 'string', 'max:100'],
            'groups.*.x' => ['required', 'numeric'],
            'groups.*.y' => ['required', 'numeric'],
            'groups.*.width' => ['required', 'numeric', 'min:120', 'max:5000'],
            'groups.*.height' => ['required', 'numeric', 'min:80', 'max:5000'],
            'groups.*.tint' => ['nullable', 'integer', 'min:0', 'max:7'],
            ...$this->setRules('groups.*'),

            'checks' => ['present', 'array'],
            'checks.*.service_check_id' => ['required', 'integer', 'distinct'],
            'checks.*.group' => ['nullable', 'string', 'max:40'],
            'checks.*.x' => ['required', 'numeric'],
            'checks.*.y' => ['required', 'numeric'],
            ...$this->setRules('checks.*'),

            'comparisons' => ['present', 'array', 'max:200'],
            'comparisons.*.key' => ['nullable', 'string', 'max:40'],
            'comparisons.*.kind' => ['required', Rule::in(['check', 'group'])],
            'comparisons.*.first' => ['required'],
            'comparisons.*.second' => ['required'],
            ...$this->setRules('comparisons.*'),
        ];
    }

    /** The rules of one fault, and which of them counts. */
    private function setRules(string $prefix): array
    {
        return [
            $prefix . '.combine' => ['nullable', Rule::enum(FaultCombine::class)],
            $prefix . '.rules' => ['nullable', 'array', 'max:10'],
            $prefix . '.rules.*.kind' => ['required', Rule::enum(FaultRuleKinds::class)],
            $prefix . '.rules.*.value' => ['required', function (string $attribute, mixed $value, Closure $fail) {
                $number = FaultNumber::parse($value);
                if ($number === null || $number < 0) {
                    $fail('Vul bij elke regel een getal van 0 of meer in.');
                }
            }],
        ];
    }

    /** A comparison joins two groups that are on the canvas, or two keurpunten that are. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $group_keys = collect($this->input('groups', []))->pluck('key')->map(fn ($key) => (string) $key)->all();
            $check_ids = collect($this->input('checks', []))->pluck('service_check_id')->map(fn ($id) => (int) $id)->all();
            $units = ServiceCheck::whereIn('id', $check_ids)->pluck('measurement_unit_id', 'id');

            foreach ($this->input('comparisons', []) as $index => $comparison) {
                $ends = [$comparison['first'] ?? null, $comparison['second'] ?? null];
                $known = ($comparison['kind'] ?? null) === 'group'
                    ? count(array_intersect(array_map('strval', $ends), $group_keys)) === 2
                    : count(array_intersect(array_map('intval', $ends), $check_ids)) === 2;

                if (!$known || (string) $ends[0] === (string) $ends[1]) {
                    $validator->errors()->add(
                        'comparisons.' . $index,
                        'Een vergelijking gaat tussen twee groepen of twee losse keurpunten op het canvas.',
                    );

                    continue;
                }

                if (($comparison['kind'] ?? null) === 'check' && $units->get((int) $ends[0]) !== $units->get((int) $ends[1])) {
                    $validator->errors()->add(
                        'comparisons.' . $index,
                        'Twee keurpunten vergelijk je alleen als ze dezelfde eenheid hebben.',
                    );
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'groups.*.name.required' => 'Geef elke groep een naam.',
            'groups.*.name.max' => 'De naam van een groep is te lang.',
            'groups.*.key.distinct' => 'Twee groepen hebben dezelfde sleutel.',
            'checks.*.service_check_id.distinct' => 'Een keurpunt staat twee keer op het canvas.',
        ];
    }
}
