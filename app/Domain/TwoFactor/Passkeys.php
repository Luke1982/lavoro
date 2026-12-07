<?php

namespace App\Domain\TwoFactor;

use App\Exceptions\Refusal;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Passkeys: a key pair made on the person's own phone or computer. The device
 * keeps the private half in its secure hardware and only uses it after a
 * fingerprint, a face or its PIN; we keep the public half and check that the
 * challenge we sent was signed with it.
 *
 * The same passkey works in the browser and in the Android app. The app's
 * WebView asks Android for it on behalf of the app, and Android only allows
 * that for a site that names the app in /.well-known/assetlinks.json; the
 * origin it then reports is the app's signing key rather than the site. Both
 * are accepted.
 *
 * Every customer works on the same address, so a phone can hold passkeys from
 * two customers for the same site. The user handle tells them apart: it is
 * derived from the customer and the user together, never the bare user id,
 * which is the same number in every customer's database.
 *
 * A passkey is made to be found by the device itself (a resident key), so it
 * can also log in on its own, without the password: the device offers it, and
 * its id tells which customer to ask.
 */
final class Passkeys
{
    private const TIMEOUT_MS = 120_000;

    private ?SerializerInterface $serializer = null;

    public function creationOptions(User $user, Request $request): string
    {
        $options = PublicKeyCredentialCreationOptions::create(
            rp: PublicKeyCredentialRpEntity::create('Lavoro', $request->getHost()),
            user: PublicKeyCredentialUserEntity::create($user->email, $this->userHandle($user), $user->name),
            challenge: random_bytes(32),
            pubKeyCredParams: [
                PublicKeyCredentialParameters::createPk(-7),
                PublicKeyCredentialParameters::createPk(-257),
            ],
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            excludeCredentials: $this->descriptors($user),
            timeout: self::TIMEOUT_MS,
        );

        return $this->toJson($options);
    }

    /** For this person's passkeys, or with nobody yet for any passkey the device holds for this site. */
    public function requestOptions(?User $user, Request $request): string
    {
        $options = PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: $request->getHost(),
            allowCredentials: $user ? $this->descriptors($user) : [],
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: self::TIMEOUT_MS,
        );

        return $this->toJson($options);
    }

    /**
     * Checks what the device made against the options it was given, and keeps
     * its public key. Anything the device sent that does not hold up -- the
     * wrong kind of answer included -- is the same refusal.
     */
    public function register(User $user, string $options_json, string $credential_json, Request $request): Passkey
    {
        try {
            $validator = AuthenticatorAttestationResponseValidator::create(
                $this->ceremonies($request)->creationCeremony(),
            );
            $record = $validator->check(
                $this->read($credential_json, PublicKeyCredential::class)->response,
                $this->read($options_json, PublicKeyCredentialCreationOptions::class),
                $request->getHost(),
            );
        } catch (Throwable $e) {
            Log::info('Passkey registration refused', ['user' => $user->id, 'error' => $e->getMessage()]);

            throw new Refusal('De passkey kon niet worden gekoppeld. Probeer het opnieuw.');
        }

        return $user->passkeys()->create([
            'name' => DeviceName::of((string) $request->userAgent()),
            'credential_id' => Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId),
            'credential' => $this->toJson($record),
        ]);
    }

    /** Which passkey the device answered with, as stored; null for an answer that cannot be read. */
    public function credentialId(string $credential_json): ?string
    {
        $credential = $this->answer($credential_json);

        return $credential ? Base64UrlSafe::encodeUnpadded($credential->rawId) : null;
    }

    /** Whether one of this person's passkeys signed the challenge in the options. */
    public function verify(User $user, string $options_json, string $credential_json, Request $request): bool
    {
        $credential = $this->answer($credential_json);
        $passkey = $credential
            ? $user->passkeys()->where('credential_id', Base64UrlSafe::encodeUnpadded($credential->rawId))->first()
            : null;

        if (!$passkey) {
            return false;
        }

        try {
            $stored = $this->read($passkey->credential, CredentialRecord::class);
            $validator = AuthenticatorAssertionResponseValidator::create(
                $this->ceremonies($request)->requestCeremony(),
            );
            $record = $validator->check(
                $stored,
                $credential->response,
                $this->read($options_json, PublicKeyCredentialRequestOptions::class),
                $request->getHost(),
                $stored->userHandle,
            );
        } catch (Throwable $e) {
            Log::info('Passkey refused', ['user' => $user->id, 'passkey' => $passkey->id, 'error' => $e->getMessage()]);

            return false;
        }

        $passkey->forceFill(['credential' => $this->toJson($record), 'last_used_at' => now()])->save();

        return true;
    }

    private function answer(string $credential_json): ?PublicKeyCredential
    {
        try {
            return $this->read($credential_json, PublicKeyCredential::class);
        } catch (Throwable) {
            return null;
        }
    }

    private function userHandle(User $user): string
    {
        return hash_hmac('sha256', tenant('id') . ':' . $user->id, config('app.key'), true);
    }

    /** @return array<int, PublicKeyCredentialDescriptor> */
    private function descriptors(User $user): array
    {
        return $user->passkeys()->pluck('credential_id')->map(fn (string $id) => PublicKeyCredentialDescriptor::create(
            PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            Base64UrlSafe::decodeNoPadding($id),
        ))->all();
    }

    private function ceremonies(Request $request): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory;
        $factory->setAllowedOrigins([$request->getSchemeAndHttpHost(), ...$this->appOrigins()]);

        return $factory;
    }

    /**
     * How the Android app introduces itself when it asks for a passkey: the
     * SHA-256 of the key that signed it, the same fingerprints assetlinks.json
     * lists.
     *
     * @return array<int, string>
     */
    private function appOrigins(): array
    {
        return array_map(
            fn (string $fingerprint) => 'android:apk-key-hash:'
                . Base64UrlSafe::encodeUnpadded(hex2bin(str_replace(':', '', $fingerprint))),
            config('services.android.sha256_cert_fingerprints', []),
        );
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function read(string $json, string $class): object
    {
        return $this->serializer()->deserialize($json, $class, 'json');
    }

    private function toJson(object $value): string
    {
        return $this->serializer()->serialize($value, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => JSON_THROW_ON_ERROR,
        ]);
    }

    private function serializer(): SerializerInterface
    {
        return $this->serializer ??= (new WebauthnSerializerFactory(AttestationStatementSupportManager::create()))
            ->create();
    }
}
