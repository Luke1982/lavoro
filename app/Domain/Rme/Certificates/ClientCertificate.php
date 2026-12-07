<?php

namespace App\Domain\Rme\Certificates;

use App\Exceptions\Refusal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;

/**
 * The RDW certificate a customer reaches RME with: a PKCS#12 file (.p12, .pfx)
 * protected by the password the RDW sends by post, or a PEM with the certificate
 * and its key. WEBREB takes it as the client certificate of the connection
 * (onDisk), the RME-API as a file in its login (pkcs12).
 *
 * Older RDW files are encrypted the way OpenSSL 3 no longer reads by default
 * (RC2-40). PHP's own reader then fails with nothing to say, so the openssl
 * program is asked again with -legacy before the file is called unreadable.
 *
 * The file is kept as uploaded (encrypted in the database, see RmeCertificate)
 * and read again each time it is used. For a connection it is written to two
 * files only this process can read, and those are removed when the work is done:
 * curl takes a certificate from a file and nowhere else.
 */
final class ClientCertificate
{
    /** The .pfx as the RDW issued it, with its password; null when a PEM was uploaded. */
    private ?string $pkcs12 = null;

    private string $password = '';

    /** @param  array<int, string>  $chain */
    private function __construct(
        private string $certificate,
        private OpenSSLAsymmetricKey $key,
        private array $chain,
    ) {}

    public static function read(string $contents, ?string $password): self
    {
        $password = (string) $password;

        if (str_contains($contents, '-----BEGIN')) {
            return self::fromPem($contents, $password);
        }

        $read = openssl_pkcs12_read($contents, $parts, $password)
            ? self::fromParts($parts['cert'] ?? '', $parts['pkey'] ?? '', $parts['extracerts'] ?? [])
            : self::fromPem(self::legacyToPem($contents, $password), '');

        $read->pkcs12 = $contents;
        $read->password = $password;

        return $read;
    }

    /**
     * The certificate as a .pfx with its password, for the RME-API's login, which
     * takes the file itself rather than a connection made with it. The RDW's own
     * file when that was uploaded; from a PEM, one made now with a password of its own.
     *
     * @return array{0: string, 1: string}
     */
    public function pkcs12(): array
    {
        if ($this->pkcs12 !== null) {
            return [$this->pkcs12, $this->password];
        }

        $password = Str::random(32);

        if (!openssl_pkcs12_export($this->certificate, $pfx, $this->key, $password, ['extracerts' => $this->chain])) {
            throw new Refusal('Van dit certificaat kon geen .pfx worden gemaakt voor de RME-API. Upload het .pfx-bestand van de RDW.');
        }

        return [$pfx, $password];
    }

    public function subject(): string
    {
        return $this->name('subject');
    }

    public function issuer(): string
    {
        return $this->name('issuer');
    }

    public function validFrom(): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($this->details()['validFrom_time_t']);
    }

    public function validUntil(): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($this->details()['validTo_time_t']);
    }

    public function fingerprint(): string
    {
        return (string) openssl_x509_fingerprint($this->certificate, 'sha256');
    }

    /**
     * Runs $work with the certificate and its key on disk, the key encrypted with
     * a passphrase made for this one use.
     *
     * @template T
     *
     * @param  callable(string $certificate_path, string $key_path, string $passphrase): T  $work
     * @return T
     */
    public function onDisk(callable $work): mixed
    {
        $directory = sys_get_temp_dir() . '/lavoro-rme-' . Str::random(24);
        File::ensureDirectoryExists($directory, 0700);

        $passphrase = Str::random(40);
        $certificate_path = $directory . '/certificate.pem';
        $key_path = $directory . '/key.pem';

        try {
            openssl_pkey_export($this->key, $key_pem, $passphrase);

            File::put($certificate_path, $this->certificate . "\n" . implode("\n", $this->chain));
            File::put($key_path, $key_pem);
            chmod($certificate_path, 0600);
            chmod($key_path, 0600);

            return $work($certificate_path, $key_path, $passphrase);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private static function fromPem(string $contents, string $password): self
    {
        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $contents, $certificates);
        $certificates = $certificates[0];

        if ($certificates === []) {
            throw new Refusal('Er staat geen certificaat in dit bestand.');
        }

        $key = openssl_pkey_get_private($contents, $password);

        if ($key === false) {
            throw new Refusal('De sleutel in dit bestand kon niet worden gelezen. Klopt het wachtwoord?');
        }

        $own = self::matching($certificates, $key);

        return self::fromParts($own, $key, array_values(array_diff($certificates, [$own])));
    }

    /**
     * @param  OpenSSLAsymmetricKey|string  $key
     * @param  array<int, string>  $chain
     */
    private static function fromParts(string $certificate, mixed $key, array $chain): self
    {
        $key = is_string($key) ? openssl_pkey_get_private($key) : $key;

        if ($certificate === '' || $key === false || !openssl_x509_check_private_key($certificate, $key)) {
            throw new Refusal('Certificaat en sleutel in dit bestand horen niet bij elkaar.');
        }

        return new self($certificate, $key, $chain);
    }

    /** @param  array<int, string>  $certificates */
    private static function matching(array $certificates, OpenSSLAsymmetricKey $key): string
    {
        foreach ($certificates as $certificate) {
            if (openssl_x509_check_private_key($certificate, $key)) {
                return $certificate;
            }
        }

        throw new Refusal('Geen van de certificaten in dit bestand hoort bij de sleutel.');
    }

    /**
     * The password goes to openssl through its environment, never on the command
     * line, where every other process on the server could read it.
     */
    private static function legacyToPem(string $contents, string $password): string
    {
        $result = Process::input($contents)
            ->env(['RME_CERTIFICATE_PASSWORD' => $password])
            ->run(['openssl', 'pkcs12', '-legacy', '-nodes', '-passin', 'env:RME_CERTIFICATE_PASSWORD']);

        if (!$result->successful() || !str_contains($result->output(), '-----BEGIN CERTIFICATE-----')) {
            throw new Refusal('Dit bestand kon niet als certificaat worden gelezen. Klopt het wachtwoord, en is het een .p12, .pfx of .pem van de RDW?');
        }

        return $result->output();
    }

    private function details(): array
    {
        return openssl_x509_parse($this->certificate) ?: [];
    }

    private function name(string $part): string
    {
        $name = $this->details()[$part] ?? [];

        return collect($name)
            ->map(fn ($value, $key) => $key . '=' . (is_array($value) ? implode(',', $value) : $value))
            ->implode(', ');
    }
}
