<?php

namespace App\Http\Requests;

use App\Domain\Faults\FaultBlocking;
use App\Domain\Faults\ServiceJobFaults;
use App\Enums\ServiceJobOutcomes;
use App\Models\ServiceJob;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Class ServiceJobUpdateRequest
 *
 * @property string|null $description
 * @property string $outcome
 * @property int|null $days_temporary_approval
 * @property string|null $completed_on
 *
 * @method \App\Models\User user($guard = null)
 */
class ServiceJobUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('servicejob'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'description' => 'nullable|string|max:1000',
            'outcome' => 'required|in:' . implode(',', array_map(fn ($oc) => $oc->value, ServiceJobOutcomes::cases())),
            'days_temporary_approval' => $this->outcome === ServiceJobOutcomes::tijdelijk_goedkeur->value ? 'required' : 'nullable' .
                '|integer|min:0|max:365',
            'completed_on' => 'required|date',
        ];
    }

    protected function passedValidation(): void
    {
        $job = request()->route('servicejob');
        if (!$job) {
            return;
        }

        $this->refuseBlockedOutcome($job);

        $incomplete = $job->incompleteCheckInstances();
        if ($incomplete->isEmpty()) {
            return;
        }

        $names = $incomplete
            ->map(fn ($ci) => $ci->serviceCheck?->name)
            ->filter()
            ->unique()
            ->values();
        $message = 'Niet alle keurpunten zijn ingevuld (' . $incomplete->count() . ' open): '
            . $names->implode(', ') . '.';
        throw ValidationException::withMessages([
            'service_checks' => $message,
        ]);
    }

    /**
     * An outcome the general settings hold back (FaultBlocking) cannot be given
     * while a reading of this keuring, or of the parts saved along with it, lies
     * outside its maximum fault.
     */
    private function refuseBlockedOutcome(ServiceJob $job): void
    {
        if (!FaultBlocking::blocks($this->outcome)) {
            return;
        }

        $jobs = $this->routeIs('servicejobs.bulkComplete') ? $job->childJobs->prepend($job) : collect([$job]);
        $faults = app(ServiceJobFaults::class);

        foreach ($jobs as $checked) {
            $result = $faults->evaluate($checked);
            if ($result['fault_count'] === 0) {
                continue;
            }

            throw ValidationException::withMessages([
                'outcome' => $this->outcome . ' kan niet: ' . $result['fault_count']
                    . ($result['fault_count'] === 1 ? ' meting valt' : ' metingen vallen')
                    . ' buiten de maximale afwijking (' . $faults->describeFailures($result) . ').',
            ]);
        }
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'description.max' => 'Beschrijving mag maximaal 1000 tekens bevatten.',
            'outcome.required' => 'Resultaat is verplicht.',
            'outcome.in' => 'Ongeldig resultaat opgegeven.',
            'days_temporary_approval.integer' => 'Tijdelijke goedkeuring moet een geheel getal zijn.',
            'days_temporary_approval.min' => 'Tijdelijke goedkeuring moet minimaal 0 dagen zijn.',
            'days_temporary_approval.max' => 'Tijdelijke goedkeuring mag maximaal 365 dagen zijn.',
            'days_temporary_approval.required' => 'Aantal dagen is verplicht wanneer het resultaat '
                . '\'tijdelijk goedkeur\' is.',
            'completed_on.required' => '\'Voltooid op\' datum is verplicht.',
            'completed_on.date' => '\'Voltooid op\' moet een geldige datum zijn.',
        ];
    }
}
