<?php

namespace App\Domain\Signals\Appointments;

use App\Domain\Signals\BaseSignal;
use App\Enums\ServiceOrderLocationAnswer;
use App\Models\Event;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * The planner answered what should happen to the place of an appointment and
 * its werkbon: the werkbon takes the appointment's location, the appointment
 * keeps the location of the werkbon it was taken off, or that werkbon gives the
 * location up. Raised once the appointment and its werkbon links are saved.
 *
 * Leaves no line of its own: ShareLocationWithServiceOrder carries the answer
 * out, and the change it makes is the line, on the appointment and the werkbon
 * alike. An answer that turns out to change nothing leaves nothing behind.
 */
class AppointmentLocationAnswered extends BaseSignal
{
    use ReadLikeTheAppointment;

    public function __construct(
        public Event $event,
        public ServiceOrder $service_order,
        public ServiceOrderLocationAnswer $answer,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'appointment.location_answered';
    }

    public static function label(): string
    {
        return 'Locatie van afspraak en werkbon gekozen';
    }

    public function subject(): Model
    {
        return $this->event;
    }

    public function activityCategory(): string
    {
        return 'event';
    }

    public function activityDescription(): ?string
    {
        return null;
    }
}
