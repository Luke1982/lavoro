<?php

namespace App\Domain\Rme\Api;

use App\Domain\Integrations\IntegrationUnavailable;
use App\Domain\Rme\Certificates\ClientCertificate;
use App\Exceptions\Refusal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The RME-API over HTTPS, as the RDW's "Aansluitdocument RME api" (1.2.2) describes
 * it: log in with the certificate, keep the JWT it returns while it is valid (ten
 * minutes in production, thirty on acceptance), and send it with every call.
 *
 * The certificate does not open the connection here, as it does for WEBREB: its
 * .pfx bytes and password go in the body of api/login, each Base64 URL-safe.
 *
 * Status codes as the document gives them: 200 taken in, 400 refused with RME's
 * reasons, 401 a token that ran out (logged in again once) or a certificate
 * refused, anything else something a later attempt may fix.
 */
final class ApiClient
{
    public const HOSTS = [
        'production' => 'https://rme-api.rdw.nl/',
        'acceptance' => 'https://rme-api.gatrdw.nl/',
    ];

    private ?string $token = null;

    private ?CarbonImmutable $token_until = null;

    public function __construct(
        private ClientCertificate $certificate,
        private string $environment,
    ) {}

    public function healthy(): bool
    {
        $response = $this->send(fn (PendingRequest $http) => $http->get($this->host()));

        return $response->successful() && strcasecmp((string) $response->json('health'), 'ok') === 0;
    }

    /** @param  array<string, mixed>  $payload */
    public function post(string $endpoint, array $payload): ApiAnswer
    {
        $response = $this->authorized(fn (PendingRequest $http) => $http->post($this->host() . $endpoint, $payload));
        $body = $response->json() ?? [];
        $result = (string) ($body['resultaat'] ?? $body['Resultaat'] ?? '');

        return match (true) {
            $response->successful() && strcasecmp($result, 'Geaccepteerd') === 0 => new ApiAnswer(true, null, $body),
            $response->status() === 400 || ($response->successful() && strcasecmp($result, 'Afgewezen') === 0) => new ApiAnswer(false, $this->messages($body) ?? 'De RME-API weigerde dit zonder reden te noemen.', $body),
            default => throw $this->failure($response, $endpoint),
        };
    }

    /**
     * The claims the token carries, from api/hello: which company the certificate
     * belongs to (BEDRYF-NR) among them.
     *
     * @return array<string, string>
     */
    public function claims(): array
    {
        $response = $this->authorized(fn (PendingRequest $http) => $http->post($this->host() . 'api/hello'));

        if (!$response->successful()) {
            throw $this->failure($response, 'api/hello');
        }

        return collect($response->json('claims') ?? [])
            ->mapWithKeys(fn (array $claim) => [(string) ($claim['type'] ?? '') => (string) ($claim['value'] ?? '')])
            ->all();
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function authorized(callable $call): Response
    {
        $response = $this->send(fn (PendingRequest $http) => $call($http->withToken($this->token())));

        if ($response->status() !== 401) {
            return $response;
        }

        $this->token = null;

        return $this->send(fn (PendingRequest $http) => $call($http->withToken($this->token())));
    }

    private function token(): string
    {
        if ($this->token !== null && $this->token_until?->isFuture()) {
            return $this->token;
        }

        [$pfx, $password] = $this->certificate->pkcs12();

        $response = $this->send(fn (PendingRequest $http) => $http->post($this->host() . 'api/login', [
            'certificaat' => self::base64Url($pfx),
            'wachtwoord' => self::base64Url($password),
        ]));

        if ($response->status() === 401) {
            throw new Refusal('De RME-API weigerde het certificaat: ' . ($response->json('melding') ?: 'geen reden genoemd') . '.');
        }

        if (!$response->successful() || !is_string($response->json('token'))) {
            throw $this->failure($response, 'api/login');
        }

        $this->token = $response->json('token');
        $this->token_until = CarbonImmutable::now()->addMinutes(max(1, (int) $response->json('geldigheidMinuten', 10) - 1));

        return $this->token;
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function send(callable $call): Response
    {
        try {
            return $call(Http::timeout(60)->connectTimeout(15)->acceptJson()->asJson()->withHeaders([
                'Accept-Language' => 'nl-NL',
                'Accept-Encoding' => 'gzip, deflate',
                'User-Agent' => 'Lavoro',
            ]));
        } catch (ConnectionException $e) {
            throw new IntegrationUnavailable('De RME-API is niet bereikbaar: ' . $e->getMessage());
        }
    }

    private function failure(Response $response, string $endpoint): Refusal
    {
        $said = $this->messages($response->json() ?? []) ?? $response->json('melding');
        $what = 'De RME-API gaf ' . $response->status() . ' bij ' . $endpoint . ($said ? ': ' . $said : '') . '.';

        return $response->status() >= 500 || $response->status() === 429
            ? new IntegrationUnavailable($what . ' Probeer het later opnieuw.')
            : new Refusal($what);
    }

    /** RME's reasons, the "omschrijving" of each "melding", in one sentence. */
    private function messages(array $body): ?string
    {
        $messages = collect($body['melding'] ?? $body['Melding'] ?? [])
            ->map(fn ($message) => is_array($message) ? ($message['omschrijving'] ?? $message['Omschrijving'] ?? null) : $message)
            ->filter(fn ($message) => is_string($message) && trim($message) !== '')
            ->map(fn (string $message) => trim($message));

        return $messages->isEmpty() ? null : $messages->implode(' ');
    }

    private function host(): string
    {
        return self::HOSTS[$this->environment] ?? self::HOSTS['production'];
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
