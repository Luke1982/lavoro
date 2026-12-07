<?php

namespace App\Domain\Rme\Webreb;

/**
 * How a WEBREB file travels: over HTTPS with the customer's RDW certificate
 * (HttpTransport), or by hand when someone makes a file to send in WEBREB
 * themselves (ManualTransport). The file and the answer are the same either way.
 */
interface Transport
{
    /**
     * Sends the file, or throws: a file that did not go is never reported as sent.
     * False when it was only made, for a person to send.
     */
    public function upload(string $proc_ident, string $reference, string $filename, string $contents): bool;

    /** @return array<int, RemoteFile> */
    public function available(): array;

    public function download(RemoteFile $file): string;

    public function confirm(string $name): void;

    public function check(): string;
}
