<?php

namespace App\Domain\Signals\Tasks;

use App\Domain\Signals\BaseSignal;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderTaskInstance;
use Illuminate\Database\Eloquent\Model;

/** Machines a taak delivered were removed again, when the taak was reopened. */
class TaskAssetsRemoved extends BaseSignal
{
    public function __construct(
        public ServiceOrder $service_order,
        public ServiceOrderTaskInstance $task_instance,
        public string $task_title,
        /** @var array<int, string> "Daikin FTXM25 (serienummer 1234)", one per machine. */
        public array $machine_labels,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'taskinstance.assets_removed';
    }

    public static function label(): string
    {
        return 'Apparatuur verwijderd bij taak';
    }

    public function activityCategory(): string
    {
        return 'status';
    }

    public function subject(): Model
    {
        return $this->service_order;
    }

    public function activityContext(): array
    {
        return array_values(array_filter([$this->service_order->customer]));
    }

    public function activityDescription(): ?string
    {
        return sprintf('Apparatuur verwijderd bij heropenen van taak "%s": %s', $this->task_title, implode(', ', $this->machine_labels));
    }
}
