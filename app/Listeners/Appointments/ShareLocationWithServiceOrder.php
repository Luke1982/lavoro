<?php

namespace App\Listeners\Appointments;

use App\Domain\Signals\Appointments\AppointmentLocationAnswered;
use App\Domain\Signals\Appointments\AppointmentLocationTakenFromServiceOrder;
use App\Domain\Signals\ServiceOrders\ServiceOrderLocationChanged;
use App\Domain\Signals\Signals;
use App\Enums\ServiceOrderLocationAnswer;
use App\Exceptions\Refusal;
use App\Models\Event;
use App\Models\Location;
use App\Models\ServiceOrder;
use App\Support\AddressFormatter;

/**
 * Carries out what the planner answered about the place of an appointment and
 * its werkbon. An answer that would change nothing (the werkbon already stands
 * there, the appointment already has a place) is left alone and says nothing.
 *
 * Both records are saved quietly and the change is told by a signal of its own,
 * which names the other record as its cause: the automatic trail would only
 * say "Locatie gewijzigd" and lose why. A location of another customer than the
 * record it would land on is refused, so the whole save fails with it.
 */
class ShareLocationWithServiceOrder
{
    /**
     * The appointment's location is read again: it was loaded before the save
     * that raised this, and still names the location it had then.
     */
    public function handle(AppointmentLocationAnswered $signal): void
    {
        $event = $signal->event->load('linkedLocation');

        match ($signal->answer) {
            ServiceOrderLocationAnswer::Apply => $this->apply($event, $signal->service_order),
            ServiceOrderLocationAnswer::Clear => $this->clear($event, $signal->service_order),
            ServiceOrderLocationAnswer::Adopt => $this->adopt($event, $signal->service_order),
        };
    }

    private function apply(Event $event, ServiceOrder $service_order): void
    {
        if (blank($event->resolved_location) || $this->sharePlace($event, $service_order)) {
            return;
        }

        $location = $event->linkedLocation;

        if ($location && (int) $location->customer_id !== (int) $service_order->customer_id) {
            throw new Refusal('Locatie ' . $location->displayName() . ' hoort bij een andere klant dan werkbon '
                . $service_order->number . '.');
        }

        $this->move($service_order, $event, ServiceOrderLocationAnswer::Apply, $location, $location ? null : $event->location);
    }

    private function clear(Event $event, ServiceOrder $service_order): void
    {
        if ($this->sharePlace($event, $service_order)) {
            $this->move($service_order, $event, ServiceOrderLocationAnswer::Clear, null, null);
        }
    }

    private function adopt(Event $event, ServiceOrder $service_order): void
    {
        $place = $service_order->place();

        if (filled($event->resolved_location) || !$place) {
            return;
        }

        $location = $place['location_id'] ? Location::find($place['location_id']) : null;

        if ($location && (int) $location->customer_id !== (int) $event->customers()->value('customers.id')) {
            throw new Refusal('Locatie ' . $location->displayName() . ' van werkbon ' . $service_order->number
                . ' hoort bij een andere klant dan de afspraak.');
        }

        $event->forceFill([
            'location_id' => $location?->id,
            'location' => $location ? null : $place['address'],
        ])->saveQuietly();
        $event->setRelation('linkedLocation', $location);

        Signals::dispatch(new AppointmentLocationTakenFromServiceOrder($event, $service_order, $location?->id, $place['name']));
    }

    private function move(
        ServiceOrder $service_order,
        Event $event,
        ServiceOrderLocationAnswer $answer,
        ?Location $location,
        ?string $text,
    ): void {
        $previous_location_id = $service_order->location_id;
        $previous_name = $this->nameOf($service_order);

        $service_order->forceFill([
            'location_id' => $location?->id,
            'execution_location' => $text,
        ])->saveQuietly();
        $service_order->setRelation('linkedLocation', $location);

        Signals::dispatch(new ServiceOrderLocationChanged(
            $service_order,
            $event,
            $answer,
            $previous_location_id,
            $previous_name,
            $location?->id,
            $this->nameOf($service_order),
        ));
    }

    /**
     * Whether the werkbon itself names the place the appointment holds, by the
     * rule of EventLocationResolver::differsFromServiceOrder(): two picked
     * locations by which they are, anything else by its address. Only the
     * werkbon's own place counts here, not its project's.
     */
    private function sharePlace(Event $event, ServiceOrder $service_order): bool
    {
        if ($event->location_id && $service_order->location_id) {
            return (int) $event->location_id === (int) $service_order->location_id;
        }

        return AddressFormatter::same(
            $event->resolved_location,
            $service_order->linkedLocation?->addressLine() ?? $service_order->execution_location,
        );
    }

    /** What the werkbon itself says it stands on, its project's place left out. */
    private function nameOf(ServiceOrder $service_order): ?string
    {
        return $service_order->linkedLocation?->displayName() ?? ($service_order->execution_location ?: null);
    }
}
