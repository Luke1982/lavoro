<?php

namespace App\Http\Controllers;

use App\Domain\Assistant\Actions\NotForTheAssistant;
use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\GoogleCalendarConnected;
use App\Domain\Signals\Users\GoogleCalendarDisconnected;
use App\Http\Requests\GoogleCalendarConnectRequest;
use App\Models\GoogleCalendarIntegration;
use App\Models\GoogleSyncedCalendar;
use App\Services\Google\GoogleCalendarApi;
use App\Services\Google\GoogleClientFactory;
use Google\Service\Oauth2;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleOAuthController extends Controller
{
    /** The code Google sent back, waiting in the session for finish() to trade it. */
    public const PENDING_CODE = 'google_oauth_code';

    public function __construct(private GoogleClientFactory $client_factory) {}

    public function start(GoogleCalendarConnectRequest $request): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        $client = $this->client_factory->unauthenticatedClient();
        $client->setState($state);

        return redirect()->away($client->createAuthUrl());
    }

    /**
     * Google sends the browser back here and waits on it, so this only checks
     * the answer and hands the browser to the profile page at once. The page
     * then calls finish() while it shows that the link is being made.
     */
    public function callback(GoogleCalendarConnectRequest $request): RedirectResponse
    {
        $expected_state = $request->session()->pull('google_oauth_state');
        if (!$expected_state || !hash_equals($expected_state, (string) $request->query('state'))) {
            return redirect()->route('me.edit')->with('error', __('google.oauth_state_mismatch'));
        }

        if ($request->has('error')) {
            return redirect()->route('me.edit')->with('error', __('google.oauth_denied'));
        }

        $code = (string) $request->query('code');
        if ($code === '') {
            return redirect()->route('me.edit')->with('error', __('google.oauth_no_code'));
        }

        $request->session()->put(self::PENDING_CODE, $code);

        return redirect()->route('me.edit');
    }

    #[NotForTheAssistant]
    public function finish(GoogleCalendarConnectRequest $request): RedirectResponse
    {
        $code = (string) $request->session()->pull(self::PENDING_CODE);
        if ($code === '') {
            return redirect()->route('me.edit');
        }

        $client = $this->client_factory->unauthenticatedClient();
        $token_set = $client->fetchAccessTokenWithAuthCode($code);

        if (isset($token_set['error'])) {
            return redirect()->route('me.edit')->with('error', __('google.oauth_token_exchange_failed'));
        }

        $granted_scopes = explode(' ', $token_set['scope'] ?? '');
        if (!in_array(config('google.calendar_scope'), $granted_scopes, true)) {
            $this->revokeAccessToken($token_set['access_token'] ?? null);

            return redirect()->route('me.edit')->with('error', __('google.oauth_missing_calendar_scope'));
        }

        $client->setAccessToken($token_set);
        $oauth = new Oauth2($client);
        $userinfo = $oauth->userinfo->get();

        $user = Auth::user();

        $incoming_refresh = $token_set['refresh_token'] ?? null;
        $existing = GoogleCalendarIntegration::where('user_id', $user->id)->first();

        if (!$incoming_refresh && !$existing) {
            $this->revokeAccessToken($token_set['access_token']);

            return redirect()->route('me.edit')->with('error', __('google.oauth_no_refresh_token'));
        }

        $attributes = [
            'google_account_email' => $userinfo->email,
            'google_account_sub' => $userinfo->id,
            'access_token' => $token_set['access_token'],
            'expires_at' => now()->addSeconds((int) ($token_set['expires_in'] ?? 3600)),
            'scopes' => explode(' ', $token_set['scope'] ?? ''),
            'connected_at' => now(),
            'disabled_at' => null,
            'last_error' => null,
        ];
        if ($incoming_refresh) {
            $attributes['refresh_token'] = $incoming_refresh;
        }

        $integration = GoogleCalendarIntegration::updateOrCreate(
            ['user_id' => $user->id],
            $attributes,
        );

        $synced_cal = GoogleSyncedCalendar::where('google_calendar_integration_id', $integration->id)
            ->where('owner_user_id', $user->id)
            ->first();

        if (!$synced_cal) {
            $service_api = app(GoogleCalendarApi::class);
            $google_cal = $service_api->createCalendar($integration, config('google.calendar_summary_own'));

            try {
                $synced_cal = DB::transaction(
                    function () use ($integration, $user, $google_cal) {
                        return GoogleSyncedCalendar::create([
                            'google_calendar_integration_id' => $integration->id,
                            'owner_user_id' => $user->id,
                            'google_calendar_id' => $google_cal->getId(),
                            'summary' => $google_cal->getSummary(),
                        ]);
                    }
                );
            } catch (\Throwable $e) {
                try {
                    $service_api->deleteCalendar($integration, $google_cal->getId());
                } catch (\Throwable $ignored) {
                }

                return redirect()->route('me.edit')->with('error', __('google.oauth_calendar_setup_failed'));
            }
        }

        Signals::dispatch(new GoogleCalendarConnected($user, $integration, $synced_cal));

        return redirect()->route('me.edit')->with('success', __('google.connected'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $integration = Auth::user()->googleCalendarIntegration;
        if ($integration) {
            Signals::dispatch(new GoogleCalendarDisconnected(Auth::user(), $integration));
        }

        return redirect()->route('me.edit')->with('success', __('google.disconnect_started'));
    }

    private function revokeAccessToken(?string $access_token): void
    {
        if (!$access_token) {
            return;
        }
        try {
            Http::asForm()->post('https://oauth2.googleapis.com/revoke', [
                'token' => $access_token,
            ]);
        } catch (\Throwable $e) {
            Log::warning(
                'Google access token revoke failed (non-fatal)',
                ['error' => $e->getMessage()],
            );
        }
    }
}
