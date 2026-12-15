<?php

namespace App\Http\Requests;

use App\Actions\Appointments\MoveAppointmentAction;
use App\Domain\Planning\Clock;
use App\Domain\Planning\Placement;
use App\Enums\ServiceOrderLocationAnswer;
use App\Http\Requests\Concerns\AuthorizesServiceOrderAlongside;
use App\Http\Requests\Concerns\ResolvesEventLocation;
use App\Http\Requests\Concerns\WarnsAboutCollisions;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventUpdateRequest extends FormRequest
{
    use AuthorizesServiceOrderAlongside;
    use ResolvesEventLocation;
    use WarnsAboutCollisions;

    public function authorize(): bool
    {
        $event = $this->route('event');
        $user = $this->user();

        return $user && $event
            && $this->mayCreateServiceOrderAlongside($user)
            && $this->mayChangeServiceOrderLocationAlongside($user)
            && $user->can('update', $event);
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'event_type_id' => ['sometimes', 'exists:event_types,id'],
            'status' => ['sometimes', 'in:Gepland,Gaande,Afgerond,Geannuleerd'],
            'start' => ['sometimes', 'date_format:Y-m-d H:i'],
            'end' => ['sometimes', 'date_format:Y-m-d H:i', 'after_or_equal:start'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'location_id' => ['sometimes', 'nullable', 'integer', $this->locationRule()],
            'is_preliminary' => ['sometimes', 'boolean'],
            'eventable_type' => ['sometimes', 'nullable', 'string', 'in:\\App\\Models\\ServiceOrder'],
            'eventable_id' => ['sometimes', 'nullable', 'exists:service_orders,id'],
            'create_service_order' => ['sometimes', 'nullable', 'boolean'],
            'executing_user_ids' => ['sometimes', 'array', 'min:1'],
            'executing_user_ids.*' => ['exists:users,id'],
            'executing_user_breaktimes' => ['sometimes', 'nullable', 'array'],
            'executing_user_breaktimes.*' => ['nullable', 'integer', 'min:0'],
            'executing_user_roles' => ['sometimes', 'nullable', 'array'],
            'executing_user_roles.*' => ['nullable', 'array'],
            'executing_user_roles.*.*' => ['integer', 'exists:user_roles,id'],
            'executing_user_diverging_times' => ['sometimes', 'nullable', 'array'],
            'executing_user_diverging_times.*.has_diverging_times' => ['nullable', 'boolean'],
            'executing_user_diverging_times.*.diverging_start' => ['nullable', 'date_format:H:i'],
            'executing_user_diverging_times.*.diverging_end' => ['nullable', 'date_format:H:i'],
            'breaktime' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'customer_id' => ['sometimes', 'required_if:create_service_order,true', 'nullable', 'exists:customers,id'],
            'service_order_customer_action' => ['sometimes', 'nullable', 'in:move'],
            'service_order_location_action' => ['sometimes', 'nullable', Rule::enum(ServiceOrderLocationAnswer::class)],
        ];
    }

    /**
     * Whether this asks for new times and nothing else: what the planner sends
     * when an appointment is dragged or stretched. That is a move, which
     * MoveAppointmentAction makes, diverging times shifting along included.
     */
    public function changesOnlyTheTimes(): bool
    {
        $keys = array_keys($this->validated());

        return $keys !== [] && array_diff($keys, ['start', 'end']) === [];
    }

    /**
     * The new start and end, sent in UTC as the planner sends them, with the
     * one not sent kept as it is.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function times(Event $event): array
    {
        $at = fn (string $key) => $this->validated($key) === null
            ? CarbonImmutable::parse($event->{$key})
            : Clock::fromMinute($this->validated($key));

        return [$at('start'), $at('end')];
    }

    /**
     * Where the change puts the appointment, asking only about whoever's place
     * in the diary it moves: the whole crew when the appointment itself moves,
     * otherwise whoever is added to it or gets other diverging times. Saving
     * the panel unchanged moves nobody, so an appointment that already overlaps
     * is not asked about again. A free time, when there is one, is one for the
     * whole crew: moving the appointment moves everybody on it.
     */
    protected function placement(): ?Placement
    {
        $event = $this->route('event');
        [$starts_at, $ends_at] = $this->times($event);
        $current = $event->executingUsers()->get();
        $current_ids = $current->pluck('id')->map(fn ($id) => (int) $id)->all();
        $crew_ids = $this->has('executing_user_ids')
            ? array_map('intval', $this->validated('executing_user_ids'))
            : $current_ids;
        $moved = Clock::toMinute($starts_at) !== Clock::toMinute($event->start)
            || Clock::toMinute($ends_at) !== Clock::toMinute($event->end);
        $stored = MoveAppointmentAction::storedDivergingTimes($current);
        $diverging = $this->divergingTimes($event, $starts_at, $ends_at, $stored);

        $asked = $moved ? $crew_ids : array_values(array_filter(
            $crew_ids,
            fn (int $id) => !in_array($id, $current_ids, true) || ($diverging[$id] ?? null) !== ($stored[$id] ?? null),
        ));

        return $asked === [] ? null : new Placement($crew_ids, [[$starts_at, $ends_at]], $event->id, $diverging, $asked);
    }

    /**
     * The diverging times the crew will work after this change, by user id: as
     * sent from the panel, shifted along on a move, or as they are.
     *
     * @param  array<int, array{diverging_start: string, diverging_end: string}>  $stored
     * @return array<int, array{diverging_start: string, diverging_end: string}>
     */
    private function divergingTimes(Event $event, CarbonImmutable $starts_at, CarbonImmutable $ends_at, array $stored): array
    {
        return $this->divergingTimesSent() ?? ($this->changesOnlyTheTimes()
            ? app(MoveAppointmentAction::class)->divergingTimesAfter($event, $starts_at, $ends_at)
            : $stored);
    }
}
