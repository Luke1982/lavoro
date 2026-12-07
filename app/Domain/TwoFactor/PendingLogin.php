<?php

namespace App\Domain\TwoFactor;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * Someone who gave the right password and has not done the second step yet.
 *
 * Nobody is logged in during that time: the session only remembers who it is
 * and in which customer's database they live, both set by the server at the
 * password check. The second step opens that database itself, the way the
 * password check does, because the tenant middleware only follows a session
 * that is logged in.
 *
 * It lasts a quarter of an hour. Whatever the steps keep in between -- the
 * mailed code, an authenticator secret that is not confirmed yet, a passkey
 * challenge -- lives in here and goes with it.
 */
final class PendingLogin
{
    private const KEY = 'two_factor.pending';

    private const LIFETIME_SECONDS = 15 * 60;

    public function __construct(private Session $session) {}

    public static function of(Session $session): self
    {
        return new self($session);
    }

    public function begin(User $user, Tenant $tenant): void
    {
        $this->session->put(self::KEY, [
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'started_at' => time(),
        ]);
    }

    public function active(): bool
    {
        $started_at = $this->session->get(self::KEY . '.started_at');

        if ($started_at === null) {
            return false;
        }

        if (time() - $started_at > self::LIFETIME_SECONDS) {
            $this->forget();

            return false;
        }

        return true;
    }

    /** Opens the customer's database the password was checked in and returns whoever is logging in. */
    public function enter(): ?User
    {
        if (!$this->active()) {
            return null;
        }

        $tenant = Tenant::on('central')->find($this->session->get(self::KEY . '.tenant_id'));

        if (!$tenant) {
            $this->forget();

            return null;
        }

        tenancy()->initialize($tenant);

        $user = User::find($this->session->get(self::KEY . '.user_id'));

        if (!$user) {
            tenancy()->end();
            $this->forget();
        }

        return $user;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->session->get(self::KEY . '.' . $key, $default);
    }

    public function put(string $key, mixed $value): void
    {
        $this->session->put(self::KEY . '.' . $key, $value);
    }

    public function pull(string $key): mixed
    {
        return $this->session->pull(self::KEY . '.' . $key);
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
    }
}
