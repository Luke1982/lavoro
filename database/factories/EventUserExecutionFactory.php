<?php

namespace Database\Factories;

use App\Enums\EventCompletionStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class EventUserExecutionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'user_id' => User::factory(),
            'completion_status' => EventCompletionStatus::completed->value,
            'actual_start' => now()->subHours(3),
            'actual_end' => now(),
            'travel_time_minutes' => 15,
            'actual_breaktime_minutes' => 30,
        ];
    }
}
