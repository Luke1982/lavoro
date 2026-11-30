<?php

namespace App\Domain\Signals\ServiceOrders;

use App\Domain\Signals\BaseSignal;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Model;

/** A werkbon was made as a copy of another, told on both and on their customer. */
class ServiceOrderCopied extends BaseSignal
{
    public function __construct(
        public ServiceOrder $copy,
        public ServiceOrder $original,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'serviceorder.copied';
    }

    public static function label(): string
    {
        return 'Werkbon gekopieerd';
    }

    public function activityCategory(): string
    {
        return 'other';
    }

    public function subject(): Model
    {
        return $this->copy;
    }

    public function activityContext(): array
    {
        return array_values(array_filter([$this->original, $this->copy->customer]));
    }

    public function activityDescription(): ?string
    {
        return 'Werkbon ' . $this->copy->number . ' gemaakt als kopie van werkbon ' . $this->original->number;
    }
}
