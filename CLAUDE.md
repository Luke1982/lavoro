# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# Local multi-tenant install on port 8199: builds it the first time (MySQL account
# via sudo when missing, .env.local, central database, panel admin, demo company),
# then starts app, both workers and Vite, and prints who logs in where. --fresh
# rebuilds it, --reset-logins sets the panel and the first user of each customer
# back to 'testtest' (the demo keeps its own).
./scripts/tenancy/dev.sh

# Start full dev stack on .env (Laravel, queue, log tail, Vite — all at once).
composer run dev

# Frontend only
npm run dev

# Production build
npm run build

# Run all tests
composer test

# Run a single test
php artisan test --filter=TestName

# Fix PHP code style
./vendor/bin/pint

# Fix JS/Vue linting
npm run fix:eslint
```

## Coding rules

-   PHP: snake_case for all variable names.
-   No inline comments; prefer clear names and docblocks only when needed.
-   Don't propose git commands or workflows.
-   Don't write tests unless asked.
-   In Laravel, always check authorization via Form Requests (`authorize()`) and/or policies.
-   Reuse the `userables` pivot with `type` column for role-like distinctions (`owner`, `executing`) — don't introduce parallel pivot tables.
-   When adding relationships, use proper morphs/`foreignIdFor` patterns.
-   Validation belongs in Form Request `rules()` only; frontend only displays `form.errors`.
-   Selecting/toggling in UI components: clicking a selected item deselects it — never add separate X / clear buttons.
-   A sortable list column is one entry in its Form Request's `sortColumns()` (`SortsList`, `ListSort`) and a `<SortableColumnHeader column="…">` on the page; never a `sort()` method in a controller.
-   Editing ticked rows together is `EditsFieldsInBulk` on the request, `UpdateInBulk` in the controller and `<BulkEditBar>` with `usePageSelection` on the page; never a page's own drawer, checked/values state or select-all code.
-   String concatenation should always be done with spaces: $string . ' some other string'
-   `docs/guide/handleiding.md` is the user manual the AI assistant answers from (`read_manual` tool). When user-facing behavior changes, update the relevant chapter in the same change.

## Signals

The layer that keeps controllers thin. A controller, action or service does the one thing it is for and announces the fact; everything that follows from that fact is a listener. See `docs/development/architecture.md#the-signal-layer`.

-   Don't chain side effects in a controller. Do the work, then `Signals::dispatch(new ImageRemoved($image))`. The activity trail, mail, Google sync and cleaning up files are listeners in `app/Listeners`, not lines in the controller.
-   Listeners subscribe by type hint and are found by Laravel's discovery — nothing is registered by hand. `handle(ImageRemoved $signal)` reacts to one signal, `handle(Signal $signal)` to every one there will ever be (that is how `RecordActivity` writes the trail).
-   A new signal extends `BaseSignal` in `app/Domain/Signals/<area>/`. Its `key()` is stored in the activity trail: never rename it, never reuse it. Whatever fields it reports itself go in `coveredFields()`, or the generic model trail logs the same change a second time.
-   Raise everything through `Signals::dispatch()`. It breaks signal loops, caps chain depth and per-request volume, and gives one cascade a single correlation id. Never `event()` a signal directly.
-   Past the per-request cap a web request is refused, not finished without its consequences. A bulk action bounds its selection in the Form Request (`LimitsBulkSelection`) and runs in `Signals::asBatch()`.
-   Signals fire immediately, inside the transaction that caused them, so a listener that writes to the database rolls back with it. A listener that leaves the database — mail, a queued job, an API — implements `ShouldHandleEventsAfterCommit`.
-   A listener may raise further signals; that is the point of the layer. A listener carrying a business rule lets its exceptions escape, so the whole operation fails with it. Only the audit trail swallows its own errors: a broken trail must not break the work it describes.
-   `ModelChanged` is the generic "this record changed", emitted by `RecordsHistory` on every create, update, delete and restore. Write a signal of your own when the fact has a name a person would use ("appointment rescheduled", "contract asset detached"), not for an ordinary column change.
-   An entry is only attached to records with `HasActivities`. A model with `RecordsHistory` and no timeline of its own must override `historyTimelines()` (and `historyLabel()`) to say where its history goes — a task's on its work order, a machine's also on its customer — or it writes entries nobody can read. Pivot writes and query-builder writes fire no model events: save through Eloquent or raise a named signal.
-   **The activity trail is written by a listener, and it is read by more than people.** `RecordActivity` turns every signal into activity rows; the timeline components on a record render them, and the AI assistant queries them through `SearchActivityTool` to answer "who changed this", "what was the price before", "what happened to this customer last week". Anything that changes a record without raising a signal is invisible to both — no timeline entry, and the assistant will truthfully say it does not know.
-   So fill in what that trail needs when you write a signal: `activityDescription()` (the Dutch sentence a person reads), `activityCategory()`, `changes()` with the value before and after per field, `activityContext()` for the other records this fact should also appear on (a work order fact belongs on the customer's timeline too), and `requiredPermission()` when the values are sensitive. An entry whose subject cannot be resolved is never shown, so `subject()` has to be the record the fact is about.

## Multi-tenancy

-   Two databases: central (`lavoro_landlord`) and one per customer. `App\Models\Central\*` set `protected $connection = 'central'`; every other model uses the default connection, which is switched per request.
-   New migrations go in `database/migrations/tenant/` (`make:migration --path=database/migrations/tenant`). A migration belongs in `database/migrations/` only if it declares `protected $connection = 'central';`.
-   A module's own tables go in `database/migrations/modules/<key>/` and exist only for customers with the module (`ModuleSchemas`, `tenants:migrate-modules`). Only for a branch module whose tables mean nothing to anyone else (RME): a stock feature that is a module for licensing (quotes, invoices) keeps its tables in `database/migrations/tenant/` and gates access, not tables. Register the path in `ModuleSchemas::PATHS`; its models live in a subfolder of `app/Models/`, and nothing outside the module may refer to its tables. See `docs/development/rme.md`.
-   The assistant sees and does what the screen lets the user see and do, a module included: every model gets a policy with `viewAny` and a noun in `RecordKinds::NOUNS` (or `UNREADABLE` with a reason), its history subject in `SearchActivityTool::SUBJECTS`, and every button is a route with a Form Request so `perform_action` reaches it. `ReadLayerCoverageTest` walks `app/Models` with its folders.
-   What a module adds to a customer, product or machine page is a module block (`app/Domain/ModuleFields`, listed in `ModuleBlocks::BLOCKS`), drawn by `ModuleBlocks.vue` from the shared `moduleBlocks` prop (no controller passes it) and saved through `/module-fields/{block}/{record}`. Never a module-specific `v-if` on a shared page. A module's notification type answers `module()` on `UserNotificationType`. See `docs/development/multi-tenancy.md#tables-only-some-customers-have`.
-   Never build a path to an uploaded file by hand. `storage_path('app/public/…')` and `Storage::url()` bypass the per-tenant disk root and fail silently — a missing file reads as "no image". Use `Storage::disk('public'|'local')`, and serve files through `/files/...` by id, never a `/storage/` URL.
-   A container singleton holding tenant state must implement `App\Support\ForgetsTenantState` and be tagged in `AppServiceProvider`. `TenantStateTest` fails if you implement it without tagging.
-   Scheduled tasks never query inline. Loop tenants in `routes/console.php`, dispatch one job per tenant, do the work in the job.
-   Queued jobs are tagged with the active tenant at dispatch. Dispatch from tenant context or the job runs against central.
-   Anything encrypted or signed with `APP_KEY` that names a record must also name the tenant. Record ids are per-tenant auto-increments and `APP_KEY` is global, so an id alone is valid in every tenant.
-   Never take a tenant id from the client — no header, query parameter or body field. Resolve it from the session, or from a central lookup keyed on a credential.
-   Email addresses are unique across all tenants, not just within one (`user_tenant_lookups`).
-   A feature is only a module if a customer could reasonably not have it. `tenant:create` defaults to no modules, so gating a stock feature breaks every new customer.
-   Anything running without a tenant must not let the `web` guard resolve a user: the database session driver writes `user_id` by asking the default guard, and that query hits the central database. See `UseLandlordGuard`.
-   Tests run on MySQL, never SQLite. The shared `TestCase` creates one tenant per run and wraps each test in transactions on both connections — do not add `RefreshDatabase`.
-   Creating or deleting a tenant needs the `lavoro_provisioner` MySQL account, which is bound to its own Linux user. A web request runs as `lavoro_app` and cannot do it. The panel writes a `tenant_provisioning_requests` row and a **second worker** does the work: `queue:work --queue=provisioning`, run as `lavoro_provisioner`. Never widen `lavoro_app`'s rights to skip that hop.
-   **Super admins are kept in the landlord database** (`tenant_super_admins`), and the user inside the customer's database is a copy of that record. Anything that replaces a customer's database -- importing their installation again, restoring a backup -- throws the copy away; `TenantSuperAdmins::sync()` writes it back, and `php artisan tenant:superadmins <tenant> --sync` does it by hand. Never create one by attaching the role directly: it then exists in a database that can be replaced, and nothing can make it again.
-   `Role::SUPERADMIN` is MajorLabel's own role inside a customer's database. `Gate::before` lets it past every policy and `hasPermission()` always returns true for it. A customer must never be able to see, create, rename or assign it — it is excluded from `Role::assignable()`, refused by name in `RoleStoreRequest`, and refused by id in the user form requests. Only the landlord panel creates one (`TenantSuperAdmins`). Add a new way to pick a role and you must exclude it there too.
-   A tenant's own MySQL login gets its rights from the stored procedure `lavoro_admin.grant_tenant_access`, never from a `GRANT` in PHP — see `docs/development/multi-tenancy.md` for why. `scripts/tenancy/setup-mysql.sh` installs it; `verify-mysql.sh` checks it still refuses anything outside the namespace.
-   Run the tests before touching the provisioning path: `sudo scripts/tenancy/setup-test-db.sh` once, then `composer test`. `IsolationTest` creates two real tenants and walks the whole creation path. Code on that path cannot be judged by reading it — every bug in it so far was invisible in the source and obvious on the first run.
-   A refusal a person can act on (`nothing to invoice`, `that coupon is used`) throws `App\Exceptions\Refusal`, which is rendered as a message on the screen. A plain `RuntimeException` becomes a 500, and a 500 in production is replaced by "Er is een serverfout opgetreden" — the explanation gets thrown away.
-   Creating a tenant rolls itself back. If any step fails, `TenantProvisioner` removes what that same call made, by the id it generated — never by database name, which would delete a healthy tenant of the same name.
-   Anything that can fail silently must be made to speak: `Artisan::call` swallows exit codes, a web server that cannot write `storage/logs` discards every error, and a worker keeps running the code and `.env` it started with. `tenancy:doctor` checks all three; do not add a fourth without a check beside it.
-   `User::$fillable` decides what `User::create()` keeps. An attribute that is validated but not fillable is dropped in silence — that is how `seat_type` and `is_admin` were both lost.

How it all fits together: `docs/development/multi-tenancy.md`. The original build plan, task by task: `docs/archive/plans/2026-06-09-multi-database-tenancy.md`.

## Logging in

After the password, an optional second step: a mailed code, an authenticator app or a passkey. Off for everyone by default; an administrator gives each user any set of methods (`two_factor_methods`), and a user with several picks one at the login. Super admins never take it. A passkey also logs in on its own from the login screen, found through the central `passkey_tenant_lookups`. See `docs/development/logging-in.md`.

-   `App\Actions\Auth\CompleteLogin` is the only place a person is logged in. Never call `Auth::login()` or `Auth::attempt()` anywhere else: a new way in goes through the second step and ends there.
-   Between the steps nobody is logged in. Who is logging in, and in which customer, lives in the session as a `PendingLogin`, set by the server at the password check. Second-step routes take a `TwoFactorPendingRequest` and get the user from `loggingIn()`.
-   Staying logged in follows the trusted device: the remember-me cookie lasts exactly as long as the device is trusted (30 days), and without one there is no remember-me. Don't hand out a remember-me cookie of your own. Forgetting devices goes through `TrustedDevices::forgetAll`, which also voids the remember-me cookies.
-   Login codes go through the `landlord` mailer, never the customer's, so a broken customer mail server cannot lock their people out.
-   `APP_ENV=local` skips the second step (`SECOND_STEP_LOCALLY=true` to try it). `tenancy:doctor` fails when local is reached under a real host name.

## Working without internet

Mechanics' screens keep working offline through one layer in `resources/js/Offline/`, under the screens. See `docs/development/offline.md`.

-   A screen becomes offline-capable by listing its address in `KEPT_PAGES` and each of its saves in `OFFLINE_ROUTES` (`Offline/routes.js`), with a `page()` that changes the props as the server would. The screen itself does not change. Never write IndexedDB code anywhere else.
-   The server leads. `OfflineMatchesServerTest` makes every save in `OFFLINE_ROUTES` on the server and on the phone, and compares the kept pages and answers as JSON. A new route needs a save in its `saves()`, sent as the screen sends it; a controller change that the phone does not follow fails it.
-   A save on a listed route goes to the same route, Form Request and controller when it is sent later. `ReplaysOfflineSaves` carries out each `X-Offline-Save` id once. Refusals must be exceptions or validation errors (4xx), never `back()->with('error')`, or the phone counts the refusal as delivered.
-   Code that stamps "now" on a save a mechanic made reads `app(OfflineContext::class)->now()`, so a save sent hours later is dated when the button was pressed.
-   The phone's storage is per login (`offlineStore`, an HMAC of tenant and user), never per tenant id.

## Integrations

Every outside system (SnelStart, e-Boekhouden, ...) goes through `app/Domain/Integrations`. See `docs/development/integrations.md`.

-   Never call an outside system's API from a controller or model. Add a capability (`Capability` + an interface in `Contracts/`) and implement it in the connector.
-   A connector only translates between the standard shapes (`Data/`) and one API. Sync rules (fingerprints, who leads, matching, missing records) live once, in `Sync/Synchronizer`.
-   Records are linked through `integrationables`, never through a `<system>_id` column on the model.
-   Connector errors are `Refusal`s with what the other side said; `IntegrationUnavailable` for anything a retry may fix.

## Project overview

Laravel 12 + Inertia + Vue 3 field-service management app (in Dutch, "Lavoro"). Tracks customers, assets, service orders, jobs, checks, tickets, materials, events/appointments, projects with milestones, documents, images and remarks.

## Backend (Laravel)

-   `app/Models/` — Eloquent models. Cross-model behavior is in `app/Models/Traits/`: `HasOwner`, `HasExecutingUsers`, `HasActivities`, `HasCustomFields`, `RemarkableTrait`.
-   `app/Http/Controllers/` — Inertia/web controllers return `inertia(...)`. `EventApiController` and `ProjectApiController` return JSON and live under `routes/api.php`.
-   `app/Http/Requests/` — Form Requests for every action. Auth in `authorize()` (policy or `hasPermission(...)`); validation in `rules()`. Naming: `{Resource}{Action}Request`.
-   `app/Policies/` — model policies referenced from Form Requests via `$user->can('view', $model)`.
-   `app/Enums/` — typed enums. Most expose a `comboBoxArray()` helper for frontend dropdowns.
-   `app/Services/` — domain services: PDF generation, mail, the e-Boekhouden SOAP client. Bookkeeping systems go through `app/Domain/Integrations` (see Integrations above).
-   `routes/web.php` — Inertia routes under the `auth` middleware group; admin block uses `admin` middleware.
-   `routes/api.php` — Sanctum-protected JSON routes (`auth:sanctum`).

### ServiceOrder stages

`ServiceOrderStage` is a user-configurable pipeline stage with three semantic booleans: `is_plannable_state`, `is_planned_state`, `is_closed_state`. `ServiceOrder::is_closed` is an appended attribute derived from `serviceOrderStage.is_closed_state`. Always go through the stage to reason about order state, not raw fields.

### Permissions

-   Roles → permissions via `permissions` and `permissionables` (polymorphic). User → roles via `roleables`.
-   `User::hasPermission(name)` returns true for admins or when granted via any role.
-   Convention: `{resource}.{action}` — e.g. `event.read`, `serviceorder.see_financials`.
-   Permissions are seeded in migrations (`2025_09_*`, `2025_10_*` and `2026_*`).
-   A new permission also needs a row in the central `seat_permission_rules` (a central migration): may a field seat carry it? The landlord panel (Rechten per plek) edits these for every customer; `User::hasPermission()`, `isAdmin()` and the `holdingEveryPermission` scope apply them. Query permission holders through that scope, never with a bare `whereHas('roles.permissions')`.

### Polymorphic patterns

All cross-model attachment uses morph-pivot tables ending in `-ables`: `eventables`, `imageables`, `remarkables`, `documentables`, `userables`, `materiables`, `activityables`, `customfieldables`, `activityables`. Each pivot links by `{model}_id`, `{model}able_type`, `{model}able_id`.

## Frontend (Inertia + Vue 3)

-   `resources/js/app.js` — Inertia bootstrap. Auto-resolves pages from `Pages/**/*.vue`; default layout is `Layouts/MainLayout.vue`.
-   `resources/js/Pages/` — Inertia pages grouped per resource (`Projects/IndexPage.vue`, `Projects/ShowPage.vue`, etc.).
-   `resources/js/Components/UI/` — shared primitives: `ComboBox`, `TextInput`, `BadgeComponent`, `EditableTextField`, `EditableGridComponent`, `ModalDialog`, `DrawerComponent`, `StepsProgressBar`, `PaginationComponent`, `SelectMenuComponent`.
-   `resources/js/Utilities/Utilities.js` — global helpers: `nlDate`, `nlTime`, `formatLocalDateAsISO`, `hasPermission`, `hasAnyPermission`, `initials`, `serviceOrderSentState/PillText/PillColorClasses`, `projectStatusClass`, `mapsLinkFromCustomer`.
-   `hasPermission` reads `usePage().props.auth.permissions` — auth/permissions are shared globally via Inertia middleware.
-   A message from the browser side goes to the notification through `showError` / `showSuccess` (`Utilities/notification.js`). Never write `usePage().props.flash` by hand: the helper replaces whatever was shown, so an older success cannot hide a new error.
-   Forms use `useForm` from `@inertiajs/vue3`. Mutating API calls (non-Inertia) go through `axios`; fetch a CSRF cookie first with `axios.get('/sanctum/csrf-cookie')` — the leading slash is required, otherwise the URL resolves relative to the current page and 404s on nested routes like `/projects/12`.

## Integrations

-   **Bookkeeping** — SnelStart, e-Boekhouden, Business Central, Exact Online, AFAS Profit and Moneybird, all as connectors in `app/Domain/Integrations` (see the Integrations section above and `docs/development/integrations.md`). Exact Online and Moneybird log in through MajorLabel's own app (`EXACT_*`, `MONEYBIRD_*` in `.env`).
-   **Google Calendar** — OAuth via `GoogleOAuthController`; webhook sync via `GoogleWebhookController`.
-   **Microsoft Graph mail** — configured via `GRAPH_TENANT_ID`, `GRAPH_CLIENT_ID`, `GRAPH_CLIENT_SECRET` env vars (requires `Mail.Send` application permission on the Azure app registration).
