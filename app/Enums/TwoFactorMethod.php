<?php

namespace App\Enums;

use Illuminate\Support\Collection;

/**
 * A way to prove it is you after the password. An administrator gives each
 * person any mix of them, or none; at the login the person picks one of what
 * they have.
 *
 * The values are stored on the user, so a case is never renamed.
 */
enum TwoFactorMethod: string
{
    case email = 'email';
    case authenticator = 'authenticator';
    case passkey = 'passkey';

    public function label(): string
    {
        return match ($this) {
            self::email => 'Code per e-mail',
            self::authenticator => 'Authenticator-app',
            self::passkey => 'Vingerafdruk of gezicht (passkey)',
        };
    }

    /** Whether the person has to link something of their own before it works. */
    public function needsEnrolment(): bool
    {
        return $this !== self::email;
    }

    /**
     * A set of methods, as the history shows it; none means the password alone.
     *
     * @param  iterable<self|string>|null  $methods
     */
    public static function labelsOf(mixed $methods): string
    {
        $labels = collect($methods ?? [])
            ->map(fn (self|string $method) => $method instanceof self ? $method : self::tryFrom($method))
            ->filter()
            ->map->label();

        return $labels->isEmpty() ? 'Uit (alleen wachtwoord)' : $labels->implode(', ');
    }

    /**
     * In the order of the cases, so the same set is always stored the same way.
     *
     * @param  iterable<self|string>  $methods
     * @return Collection<int, self>
     */
    public static function set(iterable $methods): Collection
    {
        $values = collect($methods)
            ->map(fn (self|string $method) => $method instanceof self ? $method->value : $method);

        return collect(self::cases())->filter(fn (self $method) => $values->contains($method->value))->values();
    }

    public static function comboBoxArray(): array
    {
        return array_map(fn (self $method) => [
            'id' => $method->value,
            'name' => $method->label(),
        ], self::cases());
    }
}
