<?php

namespace App\Domain\Signals\ServiceOrders;

use App\Domain\Signals\BaseSignal;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * Another monteur carries the werkbon now, or nobody does. Carries names as
 * well as ids: the trail quotes the previous lead, who may later be deleted.
 * The reason says why when nobody chose, such as being its only monteur.
 *
 * Only seen by whoever may see and choose the lead, like the widget itself.
 */
class ServiceOrderLeadChanged extends BaseSignal implements ServiceOrderSignal
{
    public function __construct(
        public ServiceOrder $service_order,
        public ?int $previous_lead_id,
        public ?string $previous_lead_name,
        public ?int $new_lead_id,
        public ?string $new_lead_name,
        public ?string $reason = null,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'serviceorder.lead_changed';
    }

    public static function label(): string
    {
        return 'Hoofdverantwoordelijke werkbon gewijzigd';
    }

    public function serviceOrder(): ServiceOrder
    {
        return $this->service_order;
    }

    public function subject(): Model
    {
        return $this->service_order;
    }

    public function activityDescription(): ?string
    {
        return $this->sentence() . ($this->reason ? ' (' . $this->reason . ')' : '');
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function requiredPermission(): ?string
    {
        return 'serviceorder.choose_lead';
    }

    public function changes(): array
    {
        return [[
            'field' => 'lead_user_id',
            'label' => 'Hoofdverantwoordelijke',
            'old_value' => $this->previous_lead_id === null ? null : (string) $this->previous_lead_id,
            'new_value' => $this->new_lead_id === null ? null : (string) $this->new_lead_id,
            'old_label' => $this->previous_lead_name,
            'new_label' => $this->new_lead_name,
        ]];
    }

    private function sentence(): string
    {
        if ($this->new_lead_name === null) {
            return $this->previous_lead_name . ' is niet langer hoofdverantwoordelijke';
        }

        if ($this->previous_lead_name === null) {
            return $this->new_lead_name . ' is hoofdverantwoordelijke geworden';
        }

        return "Hoofdverantwoordelijke gewijzigd van '" . $this->previous_lead_name
            . "' naar '" . $this->new_lead_name . "'";
    }
}
