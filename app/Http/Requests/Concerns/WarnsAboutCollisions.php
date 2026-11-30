<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Planning\AppointmentCollisions;
use App\Domain\Planning\Placement;
use App\Exceptions\AppointmentCollides;
use Illuminate\Contracts\Validation\Validator;

/**
 * An appointment that would land on another is refused once with what is in
 * the way and the nearest free time that day (AppointmentCollides), so the
 * screen can say which and ask. Sent again with `allow_collisions`, it goes;
 * sent with the free time instead, it is checked again.
 *
 * A warning rather than a rule: two appointments at once is sometimes exactly
 * what was meant, but never something to find out afterwards. What counts as
 * in the way is AppointmentCollisions' to say; a request only says where the
 * appointment would be and who would be on it.
 */
trait WarnsAboutCollisions
{
    /** Where the appointment would be and who would be on it, or null when nothing about that changes. */
    abstract protected function placement(): ?Placement;

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || $this->boolean('allow_collisions')) {
                    return;
                }

                $placement = $this->placement();
                $collision = $placement === null ? null : app(AppointmentCollisions::class)->check($this->user(), $placement);

                if ($collision !== null) {
                    throw new AppointmentCollides($collision);
                }
            },
        ];
    }

    /**
     * The diverging times as sent, by user id, or null when none were sent:
     * the times the panel says the crew will work.
     *
     * @return array<int, array{diverging_start: string, diverging_end: string}>|null
     */
    protected function divergingTimesSent(): ?array
    {
        if (!$this->has('executing_user_diverging_times')) {
            return null;
        }

        return collect($this->validated('executing_user_diverging_times') ?? [])
            ->filter(fn (array $times) => ($times['has_diverging_times'] ?? false)
                && !empty($times['diverging_start']) && !empty($times['diverging_end']))
            ->mapWithKeys(fn (array $times, $user_id) => [(int) $user_id => [
                'diverging_start' => substr($times['diverging_start'], 0, 5),
                'diverging_end' => substr($times['diverging_end'], 0, 5),
            ]])
            ->all();
    }
}
