<?php

namespace App\Listeners\ServiceOrders;

use App\Actions\ServiceOrders\ChooseServiceOrderLeadAction;
use App\Domain\ServiceOrders\Crew;
use App\Domain\Signals\Appointments\AppointmentCancelled;
use App\Domain\Signals\Appointments\AppointmentCrewChanged;
use App\Domain\Signals\Appointments\AppointmentRescheduled;
use App\Domain\Signals\Appointments\AppointmentRestored;
use App\Domain\Signals\ServiceOrders\ServiceOrderAssigned;
use App\Domain\Signals\ServiceOrders\ServiceOrderScheduled;
use App\Domain\Signals\ServiceOrders\ServiceOrderUnscheduled;
use App\Models\Event;
use App\Models\ServiceOrder;

/**
 * A monteur who is the only one on a werkbon carries it, without anyone having
 * to choose them. Checked whenever who is on a werkbon may have changed: its
 * appointments' crews, its own list, an appointment coming onto it or leaving
 * it, cancelled, removed or brought back. Once a second monteur comes along the lead
 * stays who it was; when one is left again, that one carries it.
 *
 * Taking the lead off the only monteur by hand holds until the crew changes.
 */
class LeadWithTheOnlyMonteur
{
    public function __construct(
        private readonly Crew $crew,
        private readonly ChooseServiceOrderLeadAction $choose_lead,
    ) {}

    public function handleCrewChanged(AppointmentCrewChanged $signal): void
    {
        $this->settleOrdersOf($signal->event);
    }

    public function handleCancelled(AppointmentCancelled $signal): void
    {
        $this->settleOrdersOf($signal->appointment());
    }

    public function handleRescheduled(AppointmentRescheduled $signal): void
    {
        if ($signal->cancellation_changed) {
            $this->settleOrdersOf($signal->appointment());
        }
    }

    public function handleRestored(AppointmentRestored $signal): void
    {
        $this->settleOrdersOf($signal->appointment());
    }

    public function handleAssigned(ServiceOrderAssigned $signal): void
    {
        $this->settle($signal->serviceOrder());
    }

    public function handleScheduled(ServiceOrderScheduled $signal): void
    {
        $this->settle($signal->serviceOrder());
    }

    public function handleUnscheduled(ServiceOrderUnscheduled $signal): void
    {
        $this->settle($signal->serviceOrder());
    }

    /** Read again: the appointment may have moved to another werkbon since it was loaded. */
    private function settleOrdersOf(Event $appointment): void
    {
        $appointment->serviceOrders()->get()->each(fn (ServiceOrder $service_order) => $this->settle($service_order));
    }

    private function settle(ServiceOrder $service_order): void
    {
        $only = $this->crew->onlyMember($service_order);

        if ($only) {
            $this->choose_lead->execute($service_order, $only, 'enige monteur');
        }
    }
}
