<?php

namespace App\Http\Requests;

use App\Domain\Planning\Clock;
use App\Domain\Planning\Placement;
use App\Enums\ServiceOrderLocationAnswer;
use App\Http\Requests\Concerns\AuthorizesServiceOrderAlongside;
use App\Http\Requests\Concerns\ResolvesEventLocation;
use App\Http\Requests\Concerns\WarnsAboutCollisions;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Class EventStoreRequest
 *
 * @property string|null $name
 * @property string|null $description
 * @property int $event_type_id
 * @property string $status
 * @property string $start
 * @property string $end
 * @property string|null $eventable_type
 * @property int|null $eventable_id
 */
class EventStoreRequest extends FormRequest
{
    use AuthorizesServiceOrderAlongside;
    use ResolvesEventLocation;
    use WarnsAboutCollisions;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user
            && $this->mayCreateServiceOrderAlongside($user)
            && $this->mayChangeServiceOrderLocationAlongside($user)
            && ($user->isAdmin() || $user->hasPermission('event.create'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'event_type_id' => 'required|exists:event_types,id',
            'status' => 'required|in:Gepland,Gaande,Afgerond,Geannuleerd',
            'start' => 'required|date_format:Y-m-d H:i',
            'end' => 'required|date_format:Y-m-d H:i|after_or_equal:start',
            'location' => 'nullable|string|max:255',
            'location_id' => ['nullable', 'integer', $this->locationRule()],
            'is_preliminary' => 'nullable|boolean',
            'eventable_type' => 'nullable|string|in:\\App\\Models\\ServiceOrder',
            'eventable_id' => 'nullable|exists:service_orders,id',
            'no_service_order' => 'nullable|boolean',
            'create_service_order' => 'nullable|boolean',
            'customer_id' => 'required_if:create_service_order,true|nullable|exists:customers,id',
            'service_order_location_action' => ['nullable', Rule::enum(ServiceOrderLocationAnswer::class)->only([ServiceOrderLocationAnswer::Apply])],
            'executing_user_ids' => 'required|array|min:1',
            'executing_user_ids.*' => 'exists:users,id',
            'executing_user_breaktimes' => 'nullable|array',
            'executing_user_breaktimes.*' => 'nullable|integer|min:0',
            'executing_user_roles' => 'nullable|array',
            'executing_user_roles.*' => 'nullable|array',
            'executing_user_roles.*.*' => 'integer|exists:user_roles,id',
            'executing_user_diverging_times' => 'nullable|array',
            'executing_user_diverging_times.*.has_diverging_times' => 'nullable|boolean',
            'executing_user_diverging_times.*.diverging_start' => 'nullable|date_format:H:i',
            'executing_user_diverging_times.*.diverging_end' => 'nullable|date_format:H:i',
            'breaktime' => 'nullable|integer|min:0',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (
                !$this->boolean('create_service_order')
                && !$this->boolean('no_service_order')
                && !$this->filled('eventable_id')
            ) {
                $validator->errors()->add('eventable_id', 'Koppel een werkbon aan de afspraak of maak een nieuwe aan.');
            }
        });
    }

    /** The new appointment, with whoever is on it. */
    protected function placement(): ?Placement
    {
        return Placement::at(
            $this->validated('executing_user_ids'),
            Clock::fromMinute($this->validated('start')),
            Clock::fromMinute($this->validated('end')),
            diverging_times: $this->divergingTimesSent() ?? [],
        );
    }
}
