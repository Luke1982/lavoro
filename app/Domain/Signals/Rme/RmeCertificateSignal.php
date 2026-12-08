<?php

namespace App\Domain\Signals\Rme;

use App\Domain\Signals\BaseSignal;
use App\Models\Rme\RmeCertificate;
use App\Models\Rme\RmeSetting;
use Illuminate\Database\Eloquent\Model;

/**
 * The RDW certificate Lavoro reaches RME with changed. Told on the RME settings'
 * timeline: without a certificate nothing goes to RME, so who replaced or removed
 * it, and when, is the first thing asked when it stopped.
 */
abstract class RmeCertificateSignal extends BaseSignal
{
    public function __construct(public RmeSetting $settings, public RmeCertificate $certificate)
    {
        parent::__construct();
    }

    public function subject(): Model
    {
        return $this->settings;
    }

    /** The certificate's holder and validity are on the settings page only. */
    public function requiredPermission(): ?string
    {
        return 'rme.manage';
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    /** Who it is for and until when, never the file or its password. */
    protected function describedCertificate(): string
    {
        return trim($this->certificate->subject . ($this->certificate->valid_until ? ', geldig tot ' . $this->certificate->valid_until->format('d-m-Y') : ''), ', ');
    }
}
