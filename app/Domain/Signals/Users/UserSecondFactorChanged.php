<?php

namespace App\Domain\Signals\Users;

use App\Models\User;

/**
 * Something changed in how a person passes the second step of logging in:
 * an app or passkey was linked or removed, a link was undone so it has to be
 * made again, or one or all of the devices that could skip the step were
 * forgotten.
 *
 * Which methods someone has is an ordinary column and goes through the model's
 * own history. Never carries a secret or a key.
 */
class UserSecondFactorChanged extends UserSignal
{
    public const AUTHENTICATOR_LINKED = 'authenticator_linked';

    public const PASSKEY_ADDED = 'passkey_added';

    public const PASSKEY_REMOVED = 'passkey_removed';

    public const LINK_RESET = 'link_reset';

    public const DEVICES_FORGOTTEN = 'devices_forgotten';

    public const DEVICE_FORGOTTEN = 'device_forgotten';

    public function __construct(User $user, public string $what, public ?string $name = null)
    {
        parent::__construct($user);
    }

    public static function key(): string
    {
        return 'user.second_factor_changed';
    }

    public static function label(): string
    {
        return 'Inloggen in twee stappen gewijzigd';
    }

    public function activityCategory(): string
    {
        return 'status';
    }

    protected function describe(): ?string
    {
        return match ($this->what) {
            self::AUTHENTICATOR_LINKED => 'Authenticator-app gekoppeld',
            self::PASSKEY_ADDED => 'Passkey toegevoegd' . ($this->name ? ': ' . $this->name : ''),
            self::PASSKEY_REMOVED => 'Passkey verwijderd' . ($this->name ? ': ' . $this->name : ''),
            self::LINK_RESET => 'Koppeling voor de tweede stap gewist; wordt bij de volgende keer inloggen opnieuw gemaakt',
            self::DEVICES_FORGOTTEN => 'Onthouden apparaten vergeten; elk apparaat vraagt weer om de tweede stap',
            self::DEVICE_FORGOTTEN => 'Onthouden apparaat vergeten' . ($this->name ? ': ' . $this->name : ''),
            default => null,
        };
    }

    /** Whoever may change someone's account may read this; nobody else needs to. */
    public function requiredPermission(): ?string
    {
        return 'user.update';
    }
}
