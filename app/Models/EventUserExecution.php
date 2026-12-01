<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Measure;
use App\Domain\Assistant\Reading\RecordKinds;
use App\Domain\Planning\Clock;
use App\Support\Spreadsheets\AppointmentHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * What one monteur registered on one appointment: when they started and
 * finished, their break and their travel time.
 */
class EventUserExecution extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'user_id',
        'completion_status',
        'actual_start',
        'actual_end',
        'travel_time_minutes',
        'actual_breaktime_minutes',
        'signature_base64',
    ];

    /** The names people know these by, for the assistant as for the timeline. */
    protected array $activity_labels = [
        'event_id' => 'Afspraak',
        'user_id' => 'Monteur',
        'completion_status' => 'Status',
        'actual_start' => 'Werkelijke start',
        'actual_end' => 'Werkelijke eind',
        'travel_time_minutes' => 'Reistijd (minuten)',
        'actual_breaktime_minutes' => 'Pauze (minuten)',
    ];

    protected array $activity_relations = [
        'event_id' => ['event', 'name'],
        'user_id' => ['user', 'name'],
    ];

    protected $casts = [
        'actual_start' => 'datetime',
        'actual_end' => 'datetime',
        'travel_time_minutes' => 'integer',
        'actual_breaktime_minutes' => 'integer',
    ];

    /**
     * The part of this execution that the activity trail reports on, frozen as
     * plain values so a later save cannot change what was recorded as "before".
     *
     * @return array<string, string|int|null>
     */
    public function snapshot(): array
    {
        return [
            'completion_status' => $this->completion_status,
            'actual_start' => $this->actual_start?->toDateTimeString(),
            'actual_end' => $this->actual_end?->toDateTimeString(),
            'travel_time_minutes' => (int) $this->travel_time_minutes,
            'actual_breaktime_minutes' => $this->actual_breaktime_minutes,
        ];
    }

    /**
     * The break that counts: the one the technician registered, or the one planned
     * for them when they registered none.
     */
    public function breakMinutes(int $planned_break_minutes): int
    {
        return $this->actual_breaktime_minutes ?? $planned_break_minutes;
    }

    public function hoursWorked(int $planned_break_minutes): ?float
    {
        if (!$this->actual_start || !$this->actual_end) {
            return null;
        }

        $break_hours = $this->breakMinutes($planned_break_minutes) / 60;

        return round($this->actual_start->floatDiffInHours($this->actual_end) - $break_hours, 2);
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    /** The werkbonnen of the appointment: the work these hours went to. */
    public function serviceOrders(): BelongsToMany
    {
        return $this->belongsToMany(ServiceOrder::class, 'eventables', 'event_id', 'eventable_id', 'event_id')
            ->wherePivot('eventable_type', ServiceOrder::class);
    }

    /** The registrations on appointments this person may see, as the planner shows them. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        /** Whoever the appointments' own rule keeps nothing from has nothing kept from them here either. */
        if ($user !== null && !RecordKinds::narrowsFor(Event::class, $user)) {
            return $query;
        }

        return $query->whereHas('event', fn (Builder $event) => $event->visibleTo($user));
    }

    /**
     * The hours of this registration as the planner and the project exports count
     * them (AppointmentHours): worked without the break and the planned time of
     * this monteur on this appointment, none on a cancelled appointment; and the
     * travel time, when it was filled in.
     *
     * @return array<string, Measure>
     */
    public static function assistantMeasures(): array
    {
        $hours = function (self $execution): ?AppointmentHours {
            $event = $execution->event;
            $member = $event?->executingUsers->firstWhere('id', $execution->user_id);

            return $member === null || $event->isCancelled() ? null : AppointmentHours::for($event, $member, Clock::zone());
        };
        $with = ['event.executingUsers', 'event.executions'];

        return [
            'worked_hours' => new Measure('Gewerkte uren', 'gewerkte uren van deze monteur op deze afspraak, zonder pauze', $with,
                fn (self $execution) => $hours($execution)?->worked_hours),
            'planned_hours' => new Measure('Geplande uren', 'geplande uren van deze monteur op deze afspraak, zonder pauze', $with,
                fn (self $execution) => $hours($execution)?->planned_hours),
            'travel_hours' => new Measure('Reistijd (uren)', 'reistijd van deze monteur naar deze afspraak, in uren', [],
                fn (self $execution) => $execution->travel_time_minutes === null ? null : round($execution->travel_time_minutes / 60, 2)),
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
