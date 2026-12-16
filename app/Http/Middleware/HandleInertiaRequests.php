<?php

namespace App\Http\Middleware;

use App\Domain\Assistant\Transcription\TranscriptionSetup;
use App\Domain\ModuleFields\ModuleBlocks;
use App\Domain\Offline\OfflineDay;
use App\Enums\TicketStatusses;
use App\Models\Assistant;
use App\Models\AssistantFilter;
use App\Models\Central\Package;
use App\Models\GeneralSetting;
use App\Models\InternalAnnouncement;
use App\Models\LedgerAccount;
use App\Models\Material;
use App\Models\Ticket;
use App\Models\Vehicle;
use App\Policies\AssistantPolicy;
use App\Support\PageTitle;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user_data = null;
        if ($request->user()) {
            $integration = $request->user()->hasPermission('google_calendar.connect')
                ? $request->user()->googleCalendarIntegration
                : null;

            $user_data = array_merge(
                $request->user()->only(['id', 'name', 'email', 'avatar', 'plannable']),
                [
                    'roles' => $request->user()->roles()->pluck('name')->all(),
                    'google_integration' => $integration
                        ? [
                            'email' => $integration->google_account_email,
                            'disabled_at' => $integration->disabled_at,
                        ]
                        : null,
                ]
            );
        }

        return [
            ...parent::share($request),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'extra' => $request->session()->get('extra'),
            ],
            'auth' => [
                'user' => $user_data,
                'permissions' => $request->user() ? $request->user()->permissionNames() : [],
                'isAdmin' => $request->user() ? $request->user()->isAdmin() : false,
                /** MajorLabel itself; only this account sees Technisch beheer. */
                'isSuperAdmin' => $request->user() ? $request->user()->isSuperAdmin() : false,

                /**
                 * Verdicts, not the evidence. A rule with an exception in it —
                 * the assistant is the one thing being an admin does not grant —
                 * has to be decided in one place, and that place is the policy.
                 * Anything that asks the front end to reason about permissions
                 * is a second implementation waiting to disagree with the first.
                 */
                'can' => [
                    'use_assistant' => $assistant = AssistantPolicy::licensed() && ($request->user()?->can('use', Assistant::class) ?? false),
                    /** Only where a recording can be turned into text: a button that refuses every recording is worse than none. */
                    'speak_to_assistant' => $assistant && TranscriptionSetup::configured(),
                    /** The scanner behind the plus button: whoever drives a vehicle and may read materials. */
                    'load_vehicle' => $request->user()?->can('viewAny', Material::class) && $request->user()->can('load', Vehicle::class),
                ],
            ],
            /**
             * What the menu paints on top of itself: the dot beside Storingen and
             * the count on the bell. Booleans and counts only — the menu's shape
             * lives in menu.json, and this says nothing about what it looks like.
             *
             * The storingen dot asks whether any exist rather than how many, which
             * is a cheaper question and the only one a dot can answer.
             */
            'nav' => [
                'open_tickets' => $request->user()
                    ? Ticket::visibleTo($request->user())
                        ->where('status', '!=', TicketStatusses::gesloten->value)
                        ->exists()
                    : false,
                'unread_notifications' => $request->user()
                    ? $request->user()->userNotifications()->unread()->count()
                    : 0,
            ],
            /**
             * The announcement this user has to acknowledge now, or null.
             *
             * The name is deliberately long. A page prop overrides a shared
             * prop with the same key, and 'announcement' is exactly what the
             * detail page calls its own record: the bar then read the page's
             * announcement and never went away again.
             *
             * Here and not in a route of its own: every Inertia navigation
             * refreshes this already, and after an acknowledgement the
             * controller sends back to the same page, after which the next open
             * announcement is in this prop by itself. Only what the bar draws,
             * because the rest of the record is no business of whoever has to
             * read it.
             *
             * As a function, so the query only runs when an Inertia page is
             * drawn. Every form that saves ends in a redirect, and that should
             * not pay for this.
             */
            'pendingAnnouncement' => fn () => $request->user()
                ? InternalAnnouncement::openFor($request->user())
                    ?->only(['id', 'title', 'body'])
                : null,
            /**
             * The sentence above an overview the assistant linked to with
             * ?filter=, and null everywhere else. AssistantFilter decides: only
             * on that kind's own overview, for somebody who may open it.
             */
            'assistantFilter' => fn () => AssistantFilter::bannerFor($request),
            /**
             * The parts of Lavoro that only exist once something is set up,
             * for a menu entry's "feature": ledger accounts while a connection
             * exchanges them. A function, so a redirect does not pay for it.
             */
            'features' => fn () => $request->user() && tenancy()->initialized
                ? ['ledger_accounts' => LedgerAccount::inUse()]
                : [],
            /** What a branch module adds to the page of the record this route is about. */
            'moduleBlocks' => fn () => ModuleBlocks::forRoute($request),
            /** Also on a partial reload: app.js puts it in the tab after every visit. */
            'title' => Inertia::always(fn () => PageTitle::for($request)),
            /**
             * The name of this login's corner of the phone's storage, where the
             * day's werkbonnen and the saves made without internet are kept.
             * Derived from the customer and the person, never either id itself.
             */
            'offlineStore' => fn () => $request->user() ? OfflineDay::storeKey($request->user()) : null,
            /** For the link on the login screen, which Google Play requires in the app. */
            'privacy_url' => config('app.privacy_url'),
            /** The package this customer subscribes to, for the licence card in the menu. */
            'tenant' => tenancy()->initialized ? [
                'name' => tenancy()->tenant->name,
                'package' => optional(Package::on('central')
                    ->where('key', tenancy()->tenant->package_key)->first())->name,
                'modules' => tenancy()->tenant->modules ?? [],
            ] : null,
            /**
             * The public half of the VAPID keypair, which the browser needs in
             * hand to subscribe at all. Null when the installation has no keys,
             * which is the front end's cue not to ask for permission it could
             * never act on.
             */
            'push' => [
                'vapid_public_key' => $request->user() ? config('webpush.public_key') : null,
            ],
            'location_tracking' => $request->user() ? (function () {
                $rows = GeneralSetting::whereIn('key', [
                    'location_tracking_start',
                    'location_tracking_end',
                    'location_tracking_days',
                ])->pluck('value', 'key');

                return [
                    'start' => $rows->get('location_tracking_start', '07:00'),
                    'end' => $rows->get('location_tracking_end', '18:00'),
                    'days' => array_map('intval', explode(',', $rows->get('location_tracking_days', '1,2,3,4,5'))),
                ];
            })() : null,
        ];
    }
}
