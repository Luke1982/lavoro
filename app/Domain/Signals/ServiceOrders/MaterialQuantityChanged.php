<?php

namespace App\Domain\Signals\ServiceOrders;

use App\Domain\Signals\BaseSignal;
use App\Domain\Signals\Materials\ReportsStock;
use App\Domain\Vehicles\VanStockChange;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

class MaterialQuantityChanged extends BaseSignal
{
    use ReportsStock;

    /**
     * @param  array<int, Model>  $related  Records this should also surface on.
     * @param  ?float  $stock_before  The material's stock before this booking moved it.
     * @param  ?float  $stock_after  Its stock after.
     */
    public function __construct(
        public ServiceOrder $service_order,
        public string $item_name,
        public ?float $previous_quantity,
        public float $new_quantity,
        public ?string $task_title = null,
        public array $related = [],
        public ?float $stock_before = null,
        public ?float $stock_after = null,
        public ?VanStockChange $van = null,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'serviceorder.material_quantity_changed';
    }

    public static function label(): string
    {
        return 'Materiaalaantal gewijzigd';
    }

    public function subject(): Model
    {
        return $this->service_order;
    }

    public function activityCategory(): string
    {
        return 'material';
    }

    public function activityContext(): array
    {
        return [...$this->related, ...array_filter([$this->van?->vehicle])];
    }

    public function activityMetadata(): ?array
    {
        return array_filter([
            'item_name' => $this->item_name,
            'task_title' => $this->task_title,
            'previous_quantity' => $this->previous_quantity,
            'new_quantity' => $this->new_quantity,
            'service_order_id' => $this->service_order->getKey(),
            'service_order_number' => $this->service_order->number,
        ], fn ($value) => $value !== null);
    }

    public function activityDescription(): ?string
    {
        return 'Materiaal hoeveelheid aangepast: ' . $this->item_name . ' naar ' . $this->new_quantity . $this->taskSuffix()
            . self::vanSuffix($this->van, $this->new_quantity > (float) $this->previous_quantity ? 'uit' : 'terug in');
    }

    public function changes(): array
    {
        return [[
            'field' => 'quantity',
            'label' => 'Aantal',
            'old_value' => $this->previous_quantity === null ? null : (string) $this->previous_quantity,
            'new_value' => (string) $this->new_quantity,
            'old_label' => $this->previous_quantity === null ? null : (string) $this->previous_quantity,
            'new_label' => (string) $this->new_quantity,
        ], ...self::stockChanges($this->stock_before, $this->stock_after, $this->van)];
    }

    private function taskSuffix(): string
    {
        return $this->task_title === null ? '' : ' (taak: ' . $this->task_title . ')';
    }
}
