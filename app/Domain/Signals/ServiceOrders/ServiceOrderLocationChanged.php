<?php

namespace App\Domain\Signals\ServiceOrders;

use App\Domain\Signals\BaseSignal;
use App\Domain\Signals\ChangeSentence;
use App\Enums\ServiceOrderLocationAnswer;
use App\Models\Event;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * A werkbon came to stand somewhere else because of one of its appointments:
 * it took the location picked for the appointment, or gave up the location it
 * shared with an appointment that was taken off it. The planner chose it in the
 * appointment; this is the werkbon's side of that choice.
 *
 * Told on the werkbon and on the appointment that caused it. Carries the names
 * as they were, so a location renamed or deleted later does not rewrite it.
 * Without the appointment's moment on purpose: whoever reads the werkbon may
 * not see other people's appointments, and the place is the news here.
 */
class ServiceOrderLocationChanged extends BaseSignal implements ServiceOrderSignal
{
    public function __construct(
        public ServiceOrder $service_order,
        public Event $appointment,
        public ServiceOrderLocationAnswer $answer,
        public ?int $previous_location_id,
        public ?string $previous_name,
        public ?int $new_location_id,
        public ?string $new_name,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'serviceorder.location_changed';
    }

    public static function label(): string
    {
        return 'Locatie van werkbon gewijzigd via afspraak';
    }

    public function serviceOrder(): ServiceOrder
    {
        return $this->service_order;
    }

    public function subject(): Model
    {
        return $this->service_order;
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function activityDescription(): ?string
    {
        $number = 'Werkbon ' . $this->service_order->number . ': ';

        return $this->answer === ServiceOrderLocationAnswer::Clear
            ? $number . "locatie '" . $this->previous_name . "' van de werkbon gehaald toen de afspraak op die locatie werd losgekoppeld"
            : $number . ChangeSentence::of($this->changes()) . ', overgenomen van de afspraak';
    }

    public function changes(): array
    {
        return [[
            'field' => 'location_id',
            'label' => 'Locatie',
            'old_value' => $this->previous_location_id === null ? $this->previous_name : (string) $this->previous_location_id,
            'new_value' => $this->new_location_id === null ? $this->new_name : (string) $this->new_location_id,
            'old_label' => $this->previous_name,
            'new_label' => $this->new_name,
        ]];
    }

    /** @return array<int, Event> */
    public function activityContext(): array
    {
        return [$this->appointment];
    }
}
