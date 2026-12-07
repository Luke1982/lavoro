# Logging in

Logging in can take two steps: the password, then a second confirmation. A
passkey can also log in on its own, without the password. The second step is
off for everyone to begin with, so a customer can bring it in gradually: an
administrator switches it on per person, with one or more methods. There is no
setting that switches it on or off for a whole customer. A developer's own
machine skips it even when it is on (see
[working on it locally](#working-on-it-locally)). This page explains how the two steps fit
together, where a person is in between, and what keeps them logged in
afterwards.

How the password finds the right customer's database is in
[multi-tenancy](multi-tenancy.md#how-a-request-finds-its-company). This page
starts once the password is right.

## The flow

```
POST /login ──► password right? ──► trusted device? ── yes ──► CompleteLogin ──► app
                                          │
                                          no
                                          ▼
                                    PendingLogin (session)
                                          │
                     GET /login/tweede-stap ──► code by mail / app / passkey
                                          │
                                          ▼
                                    CompleteLogin ──► app
```

`AuthController@store` checks the password with `Auth::guard()->validate()`,
which does not log anyone in. A wrong password fires the `Failed` event itself
(that is what `attempt()` used to do), so it still reaches the log that
fail2ban reads.

A right password on a device that is not trusted starts a **pending login**
(`App\Domain\TwoFactor\PendingLogin`): the user id and the customer id, kept in
the session under `two_factor.pending`, both set by the server at the password
check and never by the client. Nobody is logged in during that time. It lasts
fifteen minutes, and everything the second step keeps in between (the hash of
the mailed code, an authenticator secret that is not confirmed yet, the passkey
challenge, the count of wrong answers) lives inside it and goes with it.

The tenant middleware only follows a session that is logged in, so the second
step opens the customer's database itself: `PendingLogin::enter()` initialises
tenancy and returns the user. Every second-step route uses
`TwoFactorPendingRequest`, whose `authorize()` is the pending login and whose
`loggingIn()` enters it. An expired or vanished one goes back to the password
with a message, never a 403.

**`App\Actions\Auth\CompleteLogin` is the only place that logs a person in.**
It forgets the pending login, logs in, puts the customer in the session and
regenerates the session id. A new way into the application goes through the
second step and ends there; never call `Auth::login()` or `Auth::attempt()`
anywhere else.

## The methods

The methods are a set on the user, `two_factor_methods`: a JSON list of
`App\Enums\TwoFactorMethod` values in a plain string column, cast with
`AsEnumCollection`, default `[]`. `User::twoFactorMethods()` reads it;
`TwoFactorMethod::set()` puts a set in case order, so the same set is always
stored, and compared, the same way.

| Method | What the person does | What is stored |
| --- | --- | --- |
| `email` | types six digits from a mail | nothing on the user; a hash in the pending login |
| `authenticator` | types six digits from an app (TOTP, 30 s) | `two_factor_secret` (encrypted), `two_factor_last_step` |
| `passkey` | fingerprint, face or device PIN | one row per device in `passkeys` |

**An empty set** skips the second step at the password: `AuthController`
trusts the device straight away and logs in, so the person stays logged in for
thirty days like anyone else and the device shows on their profile.

**Any change to the set** forgets every trusted device of that person and voids
their remember-me cookies (`TrustedDevices::forgetAll` cycles the
`remember_token`), so the new set applies at their very next login, on every
device. A method taken away loses what was linked for it: the authenticator
secret, or the passkeys. Giving it back means linking it again.

**More than one method**: the second step first shows the `choose` screen, and
the person picks one for this login (`method` in the pending login,
`TwoFactorChooseRequest` accepts only the person's own). Every later screen has
"Andere manier kiezen", which posts no method and so returns to the list. With
exactly one method there is no list.

`TwoFactorController::stage()` turns the chosen method and what is linked into
the screen to show: `choose`, `email`, `authenticator`, `authenticator_setup`,
`passkey` or `passkey_setup`. A login already under way when the set was
emptied finishes with a mailed code.

**Linking always starts with a mailed code**, whether or not e-mail is one of
the person's methods. Someone who picks an authenticator or passkey that is not
linked yet first gets a code by mail, and only then sees the QR
code or the passkey button. Without that, whoever knows the password could link
their own phone to someone else's account.

- **E-mail code** (`EmailCode`): valid for ten minutes, a new one at most every
  thirty seconds. The hash is stored only after the mail went out, so a code
  that never arrived is no reason to wait. The codes go through the
  **`landlord` mailer**, our own mail server, not the customer's: a customer
  whose mail server is broken or not set up would otherwise lock all their
  people out. `ApplyTenantSender` leaves the sender of anything on the landlord
  mailer alone.
- **Authenticator app** (`AuthenticatorApp`, `pragmarx/google2fa`): one step
  either side is accepted for a phone whose clock is a little off. The step
  that was accepted is stored, and only a later one is accepted after it, so
  the same six digits work once.
- **Passkey** (`Passkeys`, `web-auth/webauthn-lib`): see below.

A device that cannot do passkeys shows that option greyed out in the list. A
person whose only method is a passkey needs another device, or a second method
from their administrator.

## Passkeys

A passkey is a key pair made on the person's device. The private half stays in
the device's secure hardware and is only used after a fingerprint, face or PIN;
the server keeps the public half and checks the signature on the challenge it
sent. Nothing biometric ever reaches the server.

- **The relying party id is the request's host name.** Passkeys therefore do
  not work on an IP address (test on `localhost`, not `127.0.0.1`), and a
  passkey made on one domain does not work on another. Moving the application
  to a new domain means everyone sets up their passkey again.
- **Two origins are accepted**: the site itself, and
  `android:apk-key-hash:<base64url SHA-256>` for every fingerprint in
  `ANDROID_SHA256_CERT_FINGERPRINTS`. The second is how the Android app
  introduces itself. The app's WebView only asks Android for a passkey on the
  app's behalf when `/.well-known/assetlinks.json` lists
  `delegate_permission/common.get_login_creds` for it; see
  [the Android guide](../install/android.md#passkeys).
- **The user handle names the customer and the user together**
  (`HMAC(APP_KEY, tenant id : user id)`). User ids are per-customer
  auto-increments, and every customer works on the same host name, so a bare id
  would be the same handle for different people in different customers.
- User verification is required; attestation is not asked for.

## A passkey on its own

Anyone with a passkey can also log in from the login screen with it alone:
"Inloggen met vingerafdruk of gezicht", no address, no password. That is not a
step skipped: a passkey is two steps in one, the device that holds it and the
fingerprint, face or PIN that unlocks it.

`PasskeyLoginController` asks the device for any passkey it holds for this
site (no `allowCredentials`), so nobody has to say who they are first. The
answer's credential id is looked up in the central `passkey_tenant_lookups`;
that opens the customer's database, where the passkey's owner is found and the
signature is checked as at the second step. Then `CompleteLogin`, and the
device is trusted like a ticked "Onthoud dit apparaat". The challenge sits in
the session under `passkey_login` and is used once.

- **The central list only points.** Whether the passkey is any good is decided
  by its signature in the customer's own database, so a stray row lets nobody
  in. `PasskeyObserver` writes a row on every save of a passkey (also each use
  at the second step, which repairs a row lost to a restored backup) and
  removes it on delete; a deleted customer takes its rows with it.
- **Passkeys are made as resident keys** (`residentKey: required`), so the
  device can find them without being told which. Ones made before that, and
  security keys that cannot store one, still work at the second step.
- A refusal is written to the auth log like a wrong code, without an address:
  none was given. The `login` rate limiter applies.

## Staying logged in

"Onthoud dit apparaat 30 dagen" on the second step, ticked by default, makes a
**trusted device** (`TrustedDevices`): a random token in an encrypted cookie,
its SHA-256 in `trusted_devices`. For thirty days from that moment, not
extended by use, the password alone logs in on that device.

The remember-me cookie follows the trusted device and ends when it does:
`CompleteLogin` sets the guard's remember duration to the minutes the device
has left. Without a trusted device there is no remember-me at all, and the
login lasts as long as the session (`SESSION_LIFETIME`, two hours idle). Before
the second step existed every login was remembered for a year. Those cookies
stay valid after the deploy, because the step is off for everyone then; they
are voided per person the moment an administrator switches it on.

A shared tablet keeps tokens for up to five people side by side. A token only
counts for the person it was made for, in the customer's database it was
stored in.

**Every trusted device of a person is forgotten** when their password changes
(`ForgetTrustedDevicesOnPasswordChange`), when an administrator changes their
methods, or when a link is reset. They or an administrator can also forget one
or all of them from the profile. Expired rows are removed the next time that
person trusts a device.

## Wrong answers

- Five wrong answers in one pending login end it: the password has to be given
  again. Asking for a new code does not reset the count.
- Each wrong answer is written to the auth log as a failed login
  (`RecordAuthFailure::wrongProof`), so fail2ban counts it with the
  passwords.
- The `two-factor` rate limiter allows 20 requests a minute per session and 120
  per IP address. The second number is high on purpose: a whole office logs in
  at eight through one address.

## Who may change what

| | The person | `user.update` |
| --- | --- | --- |
| Choose the methods (`UserPolicy::chooseSecondFactor`) | no | yes |
| Reset a link, remove a passkey, forget devices (`manageSecondFactor`) | yes | yes |

The person cannot choose their own methods, because everyone would switch the
step off. `update()` refuses the super admin, so
the customer's administrators cannot touch MajorLabel's account either.

A super admin never takes the second step: `User::twoFactorMethods()` returns
an empty set for them whatever the column holds, so they log in with the
password and get a trusted device like anyone with nothing switched on. Their
profile shows no second-step section at all.

## The trail

Changing the set is an ordinary column change and lands in the user's history
through `RecordsHistory` ("van 'Uit (alleen wachtwoord)' naar 'Code per e-mail,
Authenticator-app'"). Everything else raises
`UserSecondFactorChanged`, with one of: authenticator linked, passkey added,
passkey removed, link reset, all devices forgotten, one device forgotten. The
entries need `user.update` to read. Secrets, keys, the last accepted step and
the confirmation time are in the user's `activity_ignore` and never reach the
trail.

## Working on it locally

- **With `APP_ENV=local` the second step is skipped**: the password logs in,
  without a trusted device, so without remember-me. Set `SECOND_STEP_LOCALLY=true`
  in `.env.local` to try the second step. `tenancy:doctor` fails when
  `APP_ENV=local` is reached under anything but `localhost` or `127.0.0.1`, so
  a server set up wrongly does not quietly let everyone in on a password.
  Tests run as `testing` and always take the second step.
- `dev.sh` adds `LANDLORD_MAIL_MAILER=log` to `.env.local` unless that already
  names a mail server of our own (`LANDLORD_MAIL_HOST`), so the code lands in
  `storage/logs/laravel.log` as "Je inlogcode voor Lavoro: 123456". On the
  server that variable is left out and the landlord mailer uses SMTP; the
  doctor fails when it is set there.
- Untick "Onthoud dit apparaat" in browser probes, or the probe leaves a trusted
  device on a real user.
- Passkeys in an automated browser: Chrome's virtual authenticator over CDP
  (`WebAuthn.enable`, `WebAuthn.addVirtualAuthenticator` with
  `transport: 'internal'` and `isUserVerified: true`), on `http://localhost:8199`.
- A feature test that logs in through the form has to complete the second step:
  fake the mail, post the password, open `/login/tweede-stap`, and post the code
  from `Mail::sent(TwoFactorCodeMail::class)`.
  `AVanishedUserDoesNotBreakEveryPageTest::logIn()` does exactly that. Most
  tests use `actingAs()` and never see it.

## What is not covered

- **The admin panel at `/beheer` has no second step.** It uses the `landlord`
  guard and its own login, outside all of this.
- **There are no tests for the flow itself**: stages, linking, the five-try
  limit, trusted devices and the remember duration were checked by hand in a
  browser. The one test that walks through the login form proves only that the
  email-code path completes.

## Where to look in the code

| | |
| --- | --- |
| `app/Http/Controllers/AuthController.php` | the password step |
| `app/Http/Controllers/TwoFactorController.php` | the second step: stages, linking, refusing |
| `app/Actions/Auth/CompleteLogin.php` | the one place a person is logged in |
| `app/Http/Controllers/PasskeyLoginController.php` | logging in with a passkey alone |
| `app/Domain/TwoFactor/` | the pending login, each method, trusted devices, device names |
| `app/Http/Requests/TwoFactorPendingRequest.php` | the pending login as the permission |
| `app/Http/Controllers/UserTwoFactorController.php` | the block on the user's page |
| `resources/js/Pages/Auth/TwoFactorPage.vue` | the screen of the second step |
| `resources/js/Utilities/passkeys.js` | the browser's passkey calls, to and from base64url |

## Next

- [How one installation serves several companies](multi-tenancy.md) — how the
  password step finds the customer's database
- [What can go wrong](risks.md#7-logging-in-and-sessions) — the login risks,
  and which test catches them
