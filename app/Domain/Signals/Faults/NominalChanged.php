<?php

namespace App\Domain\Signals\Faults;

use App\Domain\Signals\BaseSignal;
use App\Models\ServiceCheck;
use Illuminate\Database\Eloquent\Model;

/**
 * A numeric keurpunt got another nominal value or unit, and with it every fault
 * worked out from them. The open keuringen of its product types are judged
 * again (RecountOpenServiceJobFaults); finished ones keep the count they were
 * closed with.
 */
class NominalChanged extends BaseSignal
{
    public function __construct(public ServiceCheck $service_check)
    {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'servicecheck.nominal_changed';
    }

    public static function label(): string
    {
        return 'Nominale waarde gewijzigd';
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function subject(): Model
    {
        return $this->service_check;
    }

    /** A keurpunt has no timeline: nothing would show the entry, so none is written. */
    public function activityDescription(): ?string
    {
        return null;
    }
}
