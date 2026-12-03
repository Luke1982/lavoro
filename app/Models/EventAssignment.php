<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Concept;
use App\Domain\Assistant\Reading\Measure;
use App\Domain\Assistant\Reading\State;
use App\Domain\Planning\Clock;
use App\Models\Traits\SeenThroughItsAppointment;
use App\Support\Spreadsheets\AppointmentHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One monteur planned on one appointment: the line the planner export and the
 * project export print per monteur per appointment, with the planned hours from
 * the moment somebody is planned and the worked hours once they register them.
 *
 * A registration (EventUserExecution) only exists once a monteur fills in their
 * times, so "the hours of the monteurs per werkbon" read from registrations
 * leaves out everybody still to come. This is the appointment's own list of
 * executing users, read as a record so the assistant can put it in a sheet,
 * count it and add it up. Read-only: who is planned is changed on the
 * appointment.
 */
#[Concept(
    what: 'Eén monteur op één afspraak, met de geplande uren vanaf het inplannen en de gewerkte uren zodra hij ze registreert. De uren van een werkbon zijn die van al zijn inzetten samen; de uren van een monteur in een periode zijn die van zijn inzetten op afspraken in die periode.',
    recognised_by: 'De monteur en de afspraak.',
)]
class EventAssignment extends Model
{
    use SeenThroughItsAppointment;

    protected $table = 'userables';

    /** The pivot's own bookkeeping, and the read receipt of internal announcements that shares its table. */
    protected $hidden = ['userable_type', 'type', 'acknowledged_at'];

    protected array $activity_labels = [
        'userable_id' => 'Afspraak',
        'user_id' => 'Monteur',
        'breaktime' => 'Geplande pauze (minuten)',
        'has_diverging_times' => 'Afwijkende tijden',
        'diverging_start' => 'Afwijkende start',
        'diverging_end' => 'Afwijkende eind',
    ];

    protected array $activity_relations = [
        'userable_id' => ['event', 'name'],
        'user_id' => ['user', 'name'],
    ];

    protected $casts = [
        'breaktime' => 'integer',
        'has_diverging_times' => 'boolean',
    ];

    /**
     * Only the monteurs on appointments that still exist: the rest of userables
     * is owners and other records' crews. Through user(), so a user query's own
     * scope (HidesSuperAdmins) keeps MajorLabel's account out here as well.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('executing_on_an_appointment', fn (Builder $query) => $query
            ->where($query->qualifyColumn('userable_type'), Event::class)
            ->where($query->qualifyColumn('type'), 'executing')
            ->whereHas('event')
            ->whereHas('user'));
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'userable_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** The werkbonnen of the appointment: the work these hours are for. */
    public function serviceOrders(): BelongsToMany
    {
        return $this->belongsToMany(ServiceOrder::class, 'eventables', 'event_id', 'eventable_id', 'userable_id')
            ->wherePivot('eventable_type', ServiceOrder::class);
    }

    /**
     * The hours as the planner and the project exports count them: planned and
     * worked without the break, none on a cancelled appointment, and the travel
     * time once it was filled in.
     *
     * @return array<string, Measure>
     */
    /**
     * Whose hours are still to be written: the afspraak is over and went ahead,
     * and this monteur has no start and end registered on it. The same rule as
     * worked_hours staying empty, asked of the database.
     *
     * @return array<string, State>
     */
    public static function assistantStates(): array
    {
        return [
            'uren_te_schrijven' => State::yesNo(
                label: 'Uren te schrijven',
                explanation: 'de afspraak is voorbij en niet geannuleerd, en deze monteur heeft er nog geen start en eind op geregistreerd',
                yes: fn (Builder $query) => $query
                    ->whereHas('event', fn (Builder $event) => $event->notCancelled()->where('end', '<', now()))
                    ->whereNotExists(fn ($registered) => $registered->selectRaw('1')
                        ->from('event_user_executions')
                        ->whereColumn('event_user_executions.event_id', $query->qualifyColumn('userable_id'))
                        ->whereColumn('event_user_executions.user_id', $query->qualifyColumn('user_id'))
                        ->whereNotNull('event_user_executions.actual_start')
                        ->whereNotNull('event_user_executions.actual_end')),
                aliases: ['geschreven' => 'nee'],
            ),
        ];
    }

    public static function assistantMeasures(): array
    {
        $hours = fn (self $assignment) => AppointmentHours::ofMember($assignment->event, $assignment->user_id, Clock::zone());
        $with = ['event.executingUsers', 'event.executions'];

        return [
            'planned_hours' => new Measure('Geplande uren', 'geplande uren van deze monteur op deze afspraak, zonder pauze', $with,
                fn (self $assignment) => $hours($assignment)?->planned_hours),
            'worked_hours' => new Measure('Gewerkte uren', 'geregistreerde uren van deze monteur op deze afspraak, zonder pauze; leeg zolang er niets geregistreerd is', $with,
                fn (self $assignment) => $hours($assignment)?->worked_hours),
            'travel_hours' => new Measure('Reistijd (uren)', 'reistijd van deze monteur naar deze afspraak, in uren', $with,
                fn (self $assignment) => $hours($assignment)?->travel_hours),
        ];
    }
}
