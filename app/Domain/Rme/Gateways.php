<?php

namespace App\Domain\Rme;

use App\Domain\Rme\Api\ApiClient;
use App\Domain\Rme\Api\ApiGateway;
use App\Domain\Rme\Contracts\RmeGateway;
use App\Domain\Rme\Data\FieldRule;
use App\Domain\Rme\Webreb\HttpTransport;
use App\Domain\Rme\Webreb\ManualTransport;
use App\Domain\Rme\Webreb\WebrebGateway;
use App\Exceptions\Refusal;
use App\Models\Rme\RmeCertificate;
use App\Models\Rme\RmeSetting;

/**
 * The gateway a customer's settings point at: WEBREB or the RME-API. The only
 * place that picks one; everything else is handed the gateway and asks it.
 */
final class Gateways
{
    private const TYPES = [WebrebGateway::class, ApiGateway::class];

    public static function for(RmeSetting $settings): RmeGateway
    {
        $type = self::type($settings->gateway);
        $certificate = self::certificate()->read();

        return match ($type) {
            WebrebGateway::class => new WebrebGateway(new HttpTransport($certificate, $settings->environment)),
            ApiGateway::class => new ApiGateway(new ApiClient($certificate, $settings->environment)),
        };
    }

    /**
     * The way a key names, without opening it: enough to ask what it needs of a
     * record (its rules) when no certificate is there yet.
     *
     * @return class-string<RmeGateway>
     */
    public static function type(string $key): string
    {
        foreach (self::TYPES as $type) {
            if ($type::key() === $key) {
                return $type;
            }
        }

        throw new Refusal('Onbekende verbinding met RME: ' . $key . '.');
    }

    /** @return array<int, string> the keys a setting may hold */
    public static function keys(): array
    {
        return array_map(fn (string $type) => $type::key(), self::TYPES);
    }

    /** @return array<int, array{id: string, name: string, description: string}> */
    public static function options(): array
    {
        return array_map(fn (string $type) => ['id' => $type::key(), 'name' => $type::label(), 'description' => $type::description()], self::TYPES);
    }

    /**
     * The most $field may hold on the way the settings point at, or null when that
     * way does not limit it: a page refuses there what RecordCheck would hold later.
     */
    public static function max(RmeSetting $settings, string $field): ?int
    {
        $type = self::type($settings->gateway);

        return collect(RmeProcess::cases())
            ->flatMap(fn (RmeProcess $process) => $type::rules($process))
            ->filter(fn (FieldRule $rule) => $rule->field === $field)
            ->map(fn (FieldRule $rule) => $rule->max())
            ->filter()
            ->max();
    }

    /**
     * WEBREB by hand: files made here, sent and answered by a person. Only on
     * request, when the automatic way is stuck; never chosen by the settings. The
     * RME-API has no files to hand over, so there is no such override for it.
     */
    public static function manual(RmeSetting $settings): WebrebGateway
    {
        if (!self::offersManual($settings)) {
            throw new Refusal('Een bestand met de hand maken kan alleen bij de verbinding via WEBREB.');
        }

        return new WebrebGateway(new ManualTransport);
    }

    public static function offersManual(RmeSetting $settings): bool
    {
        return self::type($settings->gateway) === WebrebGateway::class;
    }

    private static function certificate(): RmeCertificate
    {
        return RmeCertificate::current()
            ?? throw new Refusal('Er is nog geen RDW-certificaat geüpload. Zonder certificaat kan Lavoro niet bij RME.');
    }
}
