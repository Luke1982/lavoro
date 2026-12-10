# Working without internet

Mechanics keep working when the phone has no connection: the pages they need are on the phone, and what they save waits there until the server can be reached. Screens know nothing about it. The layer sits under them, in `resources/js/Offline/`, with a small part on the server.

## The pieces

| Where | What it does |
|---|---|
| `Offline/routes.js` | The list of saves that may wait (`OFFLINE_ROUTES`), and how each changes a page or a fetched answer while it waits. Also which pages (`KEPT_PAGES`) and axios answers (`KEPT_RESPONSES`) are kept. |
| `Offline/interceptors.js` | Two axios interceptors. Inertia sends its visits through the same axios, so these see every form, `router.*` call and axios call. |
| `Offline/outbox.js` | The queue in IndexedDB and the sender. |
| `Offline/snapshots.js` | Pages, answers and photo files, as the server sent them. |
| `Offline/day.js` | Downloads today's werkbonnen in advance. |
| `Offline/db.js` | IndexedDB `lavoro-offline`, tables `pages`, `responses`, `files`, `outbox`, `meta`. |
| `Composables/useNetworkStatus.js` | Online means: the phone has a network **and** the last request to the server did not fail for lack of a connection. Once a request fails, `/up` is asked every 10 s until it answers. |
| `resources/service-worker.js` | Keeps `/offline-shell` and the build. Serves the shell for a navigation that fails, and a photo from IndexedDB when `/files/images/...` fails. |
| `ReplaysOfflineSaves` (middleware, web + api) | Carries out each save id once; dates a replayed save at the moment it was made. |
| `OfflineContext` | Holds that moment during the request; `BaseSignal` reads it for `occurred_at` and `via = 'offline'`. |
| `OfflineDay` / `GET /offline/day` | The addresses of today's werkbonnen, keuringen, storingen and appointment answers for the logged-in person. |
| `GET /offline-shell` | The app without anybody's data, for the service worker to keep. |

## A request, step by step

**Online, a save on a listed route.** The request interceptor adds `X-Offline-Save: <uuid>`. The middleware inserts that id into `offline_saves` before the controller runs, and sets `finished_at` after a response below 400. If the connection drops while the request is under way, the error interceptor puts the save in the outbox *with the same id*. When it is sent again, the middleware finds the id and answers `{"already_received": true}` without running the controller. If the first attempt is still running it answers 409, and the phone tries again later. An attempt the server never finished (a time limit, out of memory) gives up its id after ten minutes. `PruneOfflineSavesJob` forgets finished ids after 30 days, every night.

**Offline, a save on a listed route.** The request interceptor replaces axios's adapter, so nothing goes over the network:
- For an Inertia visit, the adapter answers with a made-up Inertia response (`x-inertia: true`). It contains the stored copy of the current page, or the page on screen if there is no copy, with every waiting save laid over it. Inertia handles it like a normal redirect-back: `onSuccess` runs, forms reset, drawers close.
- For a screen's own axios call, the adapter answers 202 with the route's `answer(entry)`, such as a remark with a temporary id.

**Offline, a save on a route that is not listed.** It is rejected as a network error. The `exception` listener turns that into a flash line: *Hiervoor is internet nodig*.

**Offline, a GET.** For an Inertia visit, the stored page is returned, with waiting saves laid over it. For an axios GET on a `KEPT_RESPONSES` address, the stored answer is returned, overlaid the same way. `/sanctum/csrf-cookie` gets an empty 204, so code that asks for it first still reaches its save.

**The sender** (`outbox.flush`) runs when the connection returns, when the app comes to the foreground, and every minute while saves wait. It uses `fetch` with `redirect: 'manual'`, `Accept: application/json` and the `XSRF-TOKEN` cookie, one save at a time, oldest first. The response decides what happens:
- **Opaque redirect or 2xx:** the save is done.
- **419:** it fetches a new token and tries once more.
- **401:** the save waits; the message says to log in again.
- **409 / 429:** it is tried again later.
- **422 / 403 / 404:** the save is *refused*. It keeps the server's message and stays in the list, and the sender moves on to the next save.
- **5xx:** the save waits; after the third failure it counts as refused.

After anything was sent, the page reloads and the day is downloaded again.

## Stored copies are the server's

Pages and answers are stored exactly as the server sent them (Inertia `success` event; pages the phone made up carry `offline: true` and are not stored). Waiting saves are laid over a copy each time it is shown (`overlayPage`, `overlayResponse`). A refused save therefore leaves nothing behind on screen, and when a save is sent, the next server page simply contains it.

So a route's `page(props, entry)` must be safe to run more than once: set values, and before adding something, check whether it is already there. It finds records by the prop names they sit under (`records.js`, `RECORD_KEYS`), for example a keuring under `servicejob`, `servicejobs` or `child_jobs`.

## On the screen

`OfflineNotices` puts two `PageNotice`s in the layout's notice area, beside the Google Agenda notice: *Geen internet* (amber, can be closed until the next time the connection drops) and *De server weigerde …* (red, `tone="danger"`, stays until the refused saves are sent or thrown away). Both open the outbox drawer. On the phone, `ConnectionIndicator` in the header shows the same state as an icon with a count.

The times window gets `missing_photos` as data: per werkbon its label, the day and how many photos it still misses (`DailyPhotos::shortfallFor`); the screen words it. The photo routes' `response` counts waiting photos against those numbers, so a mechanic who took the photos offline is not told they are missing.

## Per login, never per tenant id

Every row carries `store`, the shared prop `offlineStore`: an HMAC of tenant key and user id with `APP_KEY` (`OfflineDay::storeKey`). Record ids start at 1 in every tenant, so the key has to name both. Neither id is on the client. The last key is in `meta.active_store` for the shell and the service worker. Logging out asks before throwing away waiting saves, then removes that login's rows and the key.

## Making another screen work offline

1. Put its address in `KEPT_PAGES`. If the screen fetches data with axios, put those addresses in `KEPT_RESPONSES`.
2. Add a `OFFLINE_ROUTES` entry for every save it makes. Give it a `page` function that changes the props the way the server's next page would; add `response` and `answer` if axios is involved.
3. If a record kind sits under a new prop name, add the name to `RECORD_KEYS`.
4. If the screen should be on the phone before it is opened, list it in `OfflineDay::for`.
5. Saves that stamp "now" read `app(OfflineContext::class)->now()` (see `EventExecutionController::transition`). That includes a date a rule counts by: a photo sent the next morning is attached with `created_at` set to when it was taken (`ImageController::store`), or `DailyPhotos` counts it for the wrong day and refuses the times signed after it.

Nothing in the screen itself changes. Don't write IndexedDB code anywhere else.

## Known limits

- Locally (`APP_ENV=local`) the service worker is not registered, so starting the app without internet and offline photos only work in a build. To check them locally, copy `resources/service-worker.js` to `public/service-worker.js`, register it from the console, and in Playwright set `PW_EXPERIMENTAL_SERVICE_WORKER_NETWORK_EVENTS=1` so `context.route` can cut off the worker's requests too.
- A temporary id (`offline-…`) is only replaced by the real one when the server's answer contains an `id` (the axios remark API). Removing something made offline while its save still waits takes the save out instead; a later save about something made offline through an Inertia form, once that was sent, is refused with a 404.
- Materials are not on the list. Adding a material would mean making up a priced line on the phone.
