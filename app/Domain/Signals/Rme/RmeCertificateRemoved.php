<?php

namespace App\Domain\Signals\Rme;

class RmeCertificateRemoved extends RmeCertificateSignal
{
    public static function key(): string
    {
        return 'rme.certificate_removed';
    }

    public static function label(): string
    {
        return 'RDW-certificaat verwijderd';
    }

    public function activityDescription(): ?string
    {
        return 'RDW-certificaat verwijderd: ' . $this->describedCertificate();
    }
}
