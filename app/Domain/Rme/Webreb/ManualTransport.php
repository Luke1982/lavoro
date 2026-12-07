<?php

namespace App\Domain\Rme\Webreb;

/**
 * WEBREB by hand, only when someone asks for it: the file is made here, a person
 * sends it in at bestand-diensten.rdw.nl and marks it sent. For when the automatic
 * way is stuck (a certificate refused, a changed WEBREB), never the normal course.
 */
final class ManualTransport implements Transport
{
    public function upload(string $proc_ident, string $reference, string $filename, string $contents): bool
    {
        return false;
    }

    public function available(): array
    {
        return [];
    }

    public function download(RemoteFile $file): string
    {
        return '';
    }

    public function confirm(string $name): void {}

    public function check(): string
    {
        return 'Handmatig: je verstuurt het bestand zelf in WEBREB.';
    }
}
