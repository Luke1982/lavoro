<?php

namespace App\Domain\Signals\Rme;

class RmeCertificateUploaded extends RmeCertificateSignal
{
    public static function key(): string
    {
        return 'rme.certificate_uploaded';
    }

    public static function label(): string
    {
        return 'RDW-certificaat geüpload';
    }

    public function activityDescription(): ?string
    {
        return 'RDW-certificaat geüpload: ' . $this->describedCertificate();
    }
}
