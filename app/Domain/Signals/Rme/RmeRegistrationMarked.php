<?php

namespace App\Domain\Signals\Rme;

use App\Domain\Signals\BaseSignal;
use App\Models\Rme\RmeAsset;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone said a machine is already in RME, or that it is not after all. Decides
 * whether its next keuring registers it or only reports a result, so who said so
 * belongs on the machine.
 */
class RmeRegistrationMarked extends BaseSignal
{
    public function __construct(public RmeAsset $rme_asset, public bool $registered)
    {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'rme.registration_marked';
    }

    public static function label(): string
    {
        return 'RME-registratie aangegeven';
    }

    public function subject(): Model
    {
        return $this->rme_asset->asset ?? $this->rme_asset;
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function activityContext(): array
    {
        return array_values(array_filter([$this->rme_asset->asset?->resolvedCustomer()]));
    }

    public function activityDescription(): ?string
    {
        return $this->registered
            ? 'Aangegeven dat deze machine al in RME staat'
            : 'Aangegeven dat deze machine nog niet in RME staat';
    }

    public function changes(): array
    {
        return [[
            'field' => 'rme_registered',
            'label' => 'Staat in RME',
            'old_value' => $this->registered ? '0' : '1',
            'new_value' => $this->registered ? '1' : '0',
            'old_label' => $this->registered ? 'Nee' : 'Ja',
            'new_label' => $this->registered ? 'Ja' : 'Nee',
        ]];
    }
}
