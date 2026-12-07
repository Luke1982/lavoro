<?php

namespace App\Domain\TwoFactor;

use App\Models\Company;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

/**
 * Six digits from an app such as Google Authenticator or Microsoft
 * Authenticator, renewed every thirty seconds from a secret both sides share.
 *
 * One step either side is accepted for a phone whose clock runs a little off.
 * A code is accepted once: the step it belonged to is stored, and only a later
 * step is accepted after it.
 */
final class AuthenticatorApp
{
    public function __construct(private Google2FA $google2fa) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** The QR code the app scans, as an SVG; it carries the secret, so it is only ever shown to the person themselves. */
    public function qrCode(User $user, string $secret): string
    {
        $issuer = 'Lavoro' . (($company = Company::main()?->name) ? ' ' . $company : '');
        $url = $this->google2fa->getQRCodeUrl($issuer, $user->email, $secret);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    /** The step that was accepted, or null when the code is wrong or was used before. */
    public function verify(string $secret, string $code, ?int $last_step): ?int
    {
        $code = preg_replace('/\D/', '', $code);

        if (strlen($code) !== 6) {
            return null;
        }

        $step = $this->google2fa->verifyKeyNewer($secret, $code, $last_step ?? 0, 1);

        return is_int($step) ? $step : null;
    }
}
