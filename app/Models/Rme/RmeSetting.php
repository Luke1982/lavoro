<?php

namespace App\Models\Rme;

use App\Domain\Rme\Gateways;
use App\Enums\ServiceJobOutcomes;
use App\Models\Traits\HasActivities;
use App\Models\Traits\RecordsHistory;
use Illuminate\Database\Eloquent\Model;

/**
 * How this customer reaches RME: through which gateway (see Gateways), production
 * or the RDW's acceptance environment, and which outcomes of a keuring are
 * reported. One row, with a timeline of its own: who switched the way to RME, the
 * environment, the certificate or a keurmeester's name or ID, and when.
 *
 * @property string $gateway
 * @property string $environment
 * @property array<int, string>|null $trigger_outcomes
 */
class RmeSetting extends Model
{
    use HasActivities;
    use RecordsHistory;

    public const ENVIRONMENTS = ['production' => 'Productie', 'acceptance' => 'Acceptatie (test)'];

    protected $fillable = ['gateway', 'environment', 'trigger_outcomes', 'last_exchange_at', 'last_exchange_error'];

    protected $casts = [
        'trigger_outcomes' => 'array',
        'last_exchange_at' => 'datetime',
    ];

    protected array $activity_labels = [
        'gateway' => 'Verbinding',
        'environment' => 'Omgeving',
        'trigger_outcomes' => 'Naar RME bij de uitkomst',
    ];

    /**
     * What only the settings page shows, to whoever manages RME. The environment and
     * the last exchange are on the RME page itself, for everyone who may open it.
     */
    protected array $activity_permissions = [
        'gateway' => 'rme.manage',
        'trigger_outcomes' => 'rme.manage',
    ];

    protected array $activity_ignore = ['last_exchange_at', 'last_exchange_error'];

    protected array $activity_formats = [
        'gateway' => [self::class, 'gatewayName'],
        'environment' => [self::class, 'environmentName'],
        'trigger_outcomes' => [self::class, 'outcomesList'],
    ];

    /** An approval, with or without a repair, is what RME records; a rejection is not. */
    public static function current(): self
    {
        return self::query()->firstOrCreate([], [
            'gateway' => 'webreb',
            'environment' => 'production',
            'trigger_outcomes' => [ServiceJobOutcomes::goedkeur->value, ServiceJobOutcomes::reparatie->value],
        ]);
    }

    public static function gatewayName(string $key): string
    {
        return Gateways::type($key)::label();
    }

    public static function environmentName(string $key): string
    {
        return self::ENVIRONMENTS[$key] ?? $key;
    }

    /** @param  array<int, string>  $outcomes */
    public static function outcomesList(array $outcomes): string
    {
        return $outcomes === [] ? 'geen' : implode(', ', $outcomes);
    }

    public function reports(?string $outcome): bool
    {
        return $outcome !== null && in_array($outcome, $this->trigger_outcomes ?? [], true);
    }
}
