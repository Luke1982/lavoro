<?php

namespace App\Domain\Rme\Webreb;

use App\Domain\Integrations\IntegrationUnavailable;
use App\Domain\Rme\Certificates\ClientCertificate;
use App\Exceptions\Refusal;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * WEBREB without a browser: the same screens a person uses, over HTTPS with the
 * customer's RDW certificate.
 *
 * The RDW documents those screens (manual 2 B 0279d, chapters 4 to 10) and no
 * interface for programs, so this follows the screens: it finds 'Bestand opsturen',
 * 'Bestand ophalen' and 'Bevestigen' by their text and the fields by their labels.
 * It has to be tried against the acceptance environment with a real certificate
 * before a customer relies on it. Every screen that does not look as expected is a Refusal saying
 * which one, so a changed WEBREB is reported rather than guessed at.
 *
 * The status codes are the ones chapter 10 lists.
 */
final class HttpTransport implements Transport
{
    public const HOSTS = [
        'production' => 'https://bestand-diensten.rdw.nl/',
        'acceptance' => 'https://bestand-acceptatie.rdw.nl/',
    ];

    private CookieJar $cookies;

    public function __construct(
        private ClientCertificate $certificate,
        private string $environment,
    ) {
        $this->cookies = new CookieJar;
    }

    public function upload(string $proc_ident, string $reference, string $filename, string $contents): bool
    {
        return $this->session(function (PendingRequest $http) use ($proc_ident, $reference, $filename, $contents) {
            $page = $this->screen($http, 'Bestand opsturen');
            $form = $page->form('file') ?? throw new Refusal('WEBREB toonde bij "Bestand opsturen" geen formulier om een bestand te kiezen.');

            $fields = $form['fields'];
            $fields[$this->field($form, ['procident'], 'Proc-ident')] = $proc_ident;
            $fields[$this->field($form, ['procfunc'], 'Proc-func')] = '1';
            $fields[$this->field($form, ['verwerkingscode'], 'Verwerkingscode')] = $reference;
            $fields[$this->field($form, ['md5digest', 'md5'], 'MD5-Digest')] = md5($contents);

            $parts = array_map(fn ($name, $value) => ['name' => $name, 'contents' => (string) $value], array_keys($fields), $fields);
            $parts[] = ['name' => $form['file'], 'contents' => $contents, 'filename' => $filename];

            $response = $this->checked($http->asMultipart()->post($form['action'], $parts), 'opsturen');
            $answer = new Page($form['action'], $response->body());

            if (!$answer->says('succesvol')) {
                throw new Refusal('WEBREB nam het bestand niet aan: ' . mb_strimwidth($answer->text(), 0, 300, '…'));
            }

            return true;
        });
    }

    public function available(): array
    {
        return $this->session(function (PendingRequest $http) {
            $files = [];

            foreach ($this->screen($http, 'Bestand ophalen')->rows() as $row) {
                $name = $row['bestand'] ?? $row['bestandsnaam'] ?? '';

                if ($name === '' || $row['href'] === '') {
                    continue;
                }

                $files[] = new RemoteFile(
                    $name,
                    $row['href'],
                    $row['proc-ident'] ?? $row['procident'] ?? null,
                    $row['proc-func'] ?? $row['procfunc'] ?? null,
                    $row['md5-digest'] ?? $row['md5-gdigest'] ?? null,
                );
            }

            return $files;
        });
    }

    public function download(RemoteFile $file): string
    {
        return $this->session(function (PendingRequest $http) use ($file) {
            $contents = $this->checked($http->get($file->href), 'ophalen')->body();

            if ($file->md5 !== null && $file->md5 !== '' && strcasecmp(md5($contents), $file->md5) !== 0) {
                throw new IntegrationUnavailable('Het bestand ' . $file->name . ' kwam niet volledig binnen (MD5 klopt niet).');
            }

            return $contents;
        });
    }

    public function confirm(string $name): void
    {
        $this->session(function (PendingRequest $http) use ($name) {
            $list = $this->screen($http, 'Bevestigen');
            $details = $list->exactLink($name) ?? throw new Refusal('WEBREB biedt ' . $name . ' niet aan om te bevestigen.');

            $page = new Page($details, $this->checked($http->get($details), 'bevestigen')->body());
            $form = $page->form() ?? throw new Refusal('WEBREB toonde bij het bevestigen van ' . $name . ' geen knop OK.');

            $this->checked($form['method'] === 'POST'
                ? $http->asForm()->post($form['action'], $form['fields'])
                : $http->get($form['action'], $form['fields']), 'bevestigen');
        });
    }

    public function check(): string
    {
        return $this->session(function (PendingRequest $http) {
            $home = $this->home($http);

            foreach (['Bestand opsturen', 'Bestand ophalen', 'Bevestigen'] as $screen) {
                if ($home->link($screen) === null) {
                    return 'WEBREB nam het certificaat aan, maar het scherm "' . $screen . '" ontbreekt. Is het certificaat bedoeld voor RME?';
                }
            }

            return 'WEBREB (' . ($this->environment === 'acceptance' ? 'acceptatie' : 'productie') . ') nam het certificaat aan.';
        });
    }

    /**
     * @template T
     *
     * @param  callable(PendingRequest): T  $work
     * @return T
     */
    private function session(callable $work): mixed
    {
        return $this->certificate->onDisk(function (string $certificate, string $key, string $passphrase) use ($work) {
            $http = Http::timeout(120)->connectTimeout(20)->withOptions([
                'cert' => $certificate,
                'ssl_key' => [$key, $passphrase],
                'cookies' => $this->cookies,
            ]);

            try {
                return $work($http);
            } catch (ConnectionException $e) {
                throw str_contains(strtolower($e->getMessage()), 'ssl') || str_contains(strtolower($e->getMessage()), 'certificate')
                    ? new Refusal('WEBREB weigerde de verbinding met dit certificaat: ' . $e->getMessage())
                    : new IntegrationUnavailable('WEBREB is niet bereikbaar: ' . $e->getMessage());
            }
        });
    }

    private function home(PendingRequest $http): Page
    {
        $url = self::HOSTS[$this->environment] ?? self::HOSTS['production'];

        return new Page($url, $this->checked($http->get($url), 'openen')->body());
    }

    private function screen(PendingRequest $http, string $name): Page
    {
        $url = $this->home($http)->link($name) ?? throw new Refusal('WEBREB toont geen "' . $name . '". Is het certificaat bedoeld voor RME?');

        return new Page($url, $this->checked($http->get($url), strtolower($name))->body());
    }

    /**
     * @param  array{labelled: array<string, string>}  $form
     * @param  array<int, string>  $keys
     */
    private function field(array $form, array $keys, string $label): string
    {
        foreach ($keys as $key) {
            foreach ($form['labelled'] as $labelled => $name) {
                if (str_starts_with($labelled, $key)) {
                    return $name;
                }
            }
        }

        throw new Refusal('WEBREB toonde bij "Bestand opsturen" geen veld ' . $label . '.');
    }

    private function checked(Response $response, string $doing): Response
    {
        return match (true) {
            $response->successful() => $response,
            $response->status() === 403 => throw new Refusal('WEBREB: dit certificaat mag dit proces niet gebruiken (403 bij ' . $doing . '). Klopt de proc-ident?'),
            $response->status() === 409 => throw new Refusal('WEBREB: het bestand kwam anders aan dan verstuurd of is niet meer beschikbaar (409 bij ' . $doing . ').'),
            $response->status() === 410 => throw new Refusal('WEBREB: het bestand is al opgehaald en bevestigd (410 bij ' . $doing . ').'),
            $response->status() === 413 => throw new Refusal('WEBREB: het bestand is te groot (413 bij ' . $doing . ').'),
            default => throw new IntegrationUnavailable('WEBREB gaf ' . $response->status() . ' bij ' . $doing . '. Probeer het later opnieuw.'),
        };
    }
}
