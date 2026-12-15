<?php

namespace App\Domain\Signals\Appointments;

use App\Domain\Planning\Clock;
use App\Domain\Signals\BaseSignal;
use App\Enums\EventTrigger;
use App\Models\Event;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * A werkbon was taken off an appointment that had no place of its own, and the
 * planner chose to keep the werkbon's place on the appointment. Without that
 * the appointment would quietly have gone to the customer's own address.
 *
 * An appointment fact, so Google gets the address; but not a moment anyone
 * hung a standard e-mail on: the visit stays where it was.
 */
class AppointmentLocationTakenFromServiceOrder extends BaseSignal implements AppointmentSignal
{
    use ReadLikeTheAppointment;

    public function __construct(
        public Event $event,
        public ServiceOrder $service_order,
        public ?int $location_id,
        public string $name,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'appointment.location_taken_from_service_order';
    }

    public static function label(): string
    {
        return 'Locatie van werkbon op afspraak gehouden';
    }

    public function appointment(): Event
    {
        return $this->event;
    }

    public function emailTrigger(): ?EventTrigger
    {
        return null;
    }

    public function appointmentStillExists(): bool
    {
        return true;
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
        $moment = $this->event->start ? ' van ' . Clock::toLocal($this->event->start)->format('d-m-Y H:i') : '';

        return 'Afspraak' . $moment . ' houdt locatie ' . $this->name . ' van werkbon '
            . $this->service_order->number . ', nu die werkbon eraf is';
    }

    public function changes(): array
    {
        return [[
            'field' => $this->location_id === null ? 'location' : 'location_id',
            'label' => 'Locatie',
            'old_value' => null,
            'new_value' => $this->location_id === null ? $this->name : (string) $this->location_id,
            'old_label' => null,
            'new_label' => $this->name,
        ]];
    }

    /** @return array<int, ServiceOrder> */
    public function activityContext(): array
    {
        return [$this->service_order];
    }
}
