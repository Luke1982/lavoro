# Working without internet

Mechanics keep working when the phone has no connection: the pages they need are on the phone, and what they save waits there until the server can be reached. Screens know nothing about it. The layer sits under them, in `resources/js/Offline/`, with a small part on the server.

## The pieces

| Where | What it does |
|---|---|
| `Offline/routes.js` | The list of saves that may wait (`OFFLINE_ROUTES`), and how each changes a page or a fetched answer while it waits. Also which pages (`KEPT_PAGES`) and axios answers (`KEPT_RESPONSES`) are kept. |
| `Offline/records.js` | Finds a record on a page by the prop names it sits under (`RECORD_KEYS`). |
| `Offline/interceptors.js` | Two axios interceptors. Inertia sends its visits through the same axios, so these see every form, `router.*` call and axios call. |
| `Offline/outbox.js` | The queue in IndexedDB and the sender. |
| `Offline/snapshots.js` | Pages, answers and photo files, as the server sent them. |
| `Offline/day.js` | Downloads today's werkbonnen in advance, and the planner's list of this week and the next. |
| `Offline/weeks.js` | The planner's weeks: which are downloaded in advance, and which kept week to show instead of one that is not there (`keptWeekInstead`). |
| `Offline/codes.js` | A list the phone keeps for finding a scanned code without asking the server (`keptCodeList`). |
| `Offline/materials.js`, `Offline/products.js` | The material list and the product list, each a `keptCodeList`. |
| `Offline/db.js` | IndexedDB `lavoro-offline` (version 3), tables `pages`, `responses`, `files`, `outbox`, `materials`, `products`, `meta`. |
| `Composables/useNetworkStatus.js` | Online means: the phone has a network **and** the last request to the server did not fail for lack of a connection. Once a request fails, `/up` is asked every 10 s until it answers. |
| `resources/service-worker.js` | Keeps `/offline-shell` and the build. Serves the shell for a navigation that fails, and a photo from IndexedDB when `/files/images/...` fails. |
| `ReplaysOfflineSaves` (middleware, web + api) | Carries out each save id once; dates a replayed save at the moment it was made. |
| `OfflineContext` | Holds that moment during the request; `BaseSignal` reads it for `occurred_at` and `via = 'offline'`. |
| `OfflineDay` / `GET /offline/day` | The addresses of the planner and of today's werkbonnen, keuringen, storingen and appointment answers for the logged-in person. |
| `OfflineMaterials` / `GET /offline/materials` | The material list for scanning: whole, or with `since` what changed plus the ids of all materials. |
| `OfflineProducts` / `GET /offline/products` | The product list for scanning, the same way, with the open tasks that deliver a product. |
| `GET /offline-shell` | The app without anybody's data, for the service worker to keep. |

## A request, step by step

**Online, a save on a listed route.** The request interceptor adds `X-Offline-Save: <uuid>`. The middleware inserts that id into `offline_saves` before the controller runs, and sets `finished_at` after a response below 400. If the connection drops while the request is under way, the error interceptor puts the save in the outbox *with the same id*. When it is sent again, the middleware finds the id and does not run the controller again: it answers with the JSON the first attempt answered, kept in `offline_saves.answer` (up to 16 KB), so the phone still learns the id of what that save made; `{"already_received": true}` when the first answer was a redirect or a page. If the first attempt is still running it answers 409, and the phone tries again later. An attempt the server never finished (a time limit, out of memory) gives up its id after ten minutes. `PruneOfflineSavesJob` forgets finished ids after 30 days, every night.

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

So a route's `page(props, entry)` must be safe to run more than once: set values, and before adding something, check whether it is already there. It finds records by the prop names they sit under (`RECORD_KEYS` in `records.js`), for example a keuring under `servicejob`, `servicejobs` or `child_jobs`, and writes a field only on a copy that has it (`setShown`, `assignSent`): each screen gets its own set of fields, and the server's next page would not add one. A kept axios answer gets the route's `response`, or else its `page`, which finds the records in an answer the same way.

Copies are kept (`keepsCopies`) for people who can be planned (`auth.user.plannable`), and for anyone on a phone or tablet (`pointer: coarse`, so also when it is held sideways): office staff on a phone lose the connection just the same. Someone at a desk has internet and keeps none. The planner asks for its week every five seconds; an answer that is the same as the last one is written again only after an hour (`keepResponse`).

## On the screen

`OfflineNotices` puts two `PageNotice`s in the layout's notice area, beside the Google Agenda notice: *Geen internet* (amber, can be closed until the next time the connection drops) and *De server weigerde …* (red, `tone="danger"`, stays until the refused saves are sent or thrown away). Both open the outbox drawer. On the phone, `ConnectionIndicator` in the header shows the same state as an icon with a count.

The times window gets `missing_photos` as data: per werkbon its label, the day and how many photos it still misses (`DailyPhotos::shortfallFor`); the screen words it. The photo routes' `response` counts waiting photos against those numbers, so a mechanic who took the photos offline is not told they are missing.

## Per login, never per tenant id

Every row carries `store`, the shared prop `offlineStore`: an HMAC of tenant key and user id with `APP_KEY` (`OfflineDay::storeKey`). Record ids start at 1 in every tenant, so the key has to name both. Neither id is on the client. The last key is in `meta.active_store` for the shell and the service worker. Logging out asks before throwing away waiting saves, then removes that login's rows and the key.

## The material and product lists

Scanning a barcode looks the code up on the phone, in the `materials` table, by the multi-entry index `codes` (`<login>|<code in lower case>`); a lookup takes under a millisecond at 50,000 materials. Only when the phone finds nothing, or the list was never downloaded, does the scanner ask `GET /combo/materials/code`. The two match a code by the same rule (`ScannedCode` on the server, `codes.js` on the phone): whole codes, any case, the article code, the vendor code and every supplier's article number, a 12-digit UPC also as a 13-digit EAN with a leading zero. The server answers in the phone's shape (`OfflineMaterials::row`), so the scanner treats both alike.

`syncMaterials` runs at start, in the foreground, when the connection returns and when the scanner opens, at most every ten minutes per login, for anyone with `material.read`; someone who lost that right loses the list, and logging out waits for a download under way before removing it. The first time it takes the whole list; after that `since` the last `synced_at`, minus five minutes on the server for a save still under way, and the ids of every material so the phone drops deleted ones. Once a day it takes the whole list again. The rows go in and the deleted ones go out in one transaction (`putAndKeep`). The list holds codes, name, unit and stock, never a price.

A supplier's article number lives in the `suppliables` pivot, and its name on the supplier, where a removed link or a deleted supplier leaves no date. `MarkScannedCodesChangedForPhones` moves the materials' and products' `updated_at` (quietly: the signal is the history entry) on every link, change and unlink, and when a supplier is renamed or deleted, so the next `since` carries it. A new way to change what the list holds must move `updated_at` too. A renamed unit raises no signal and reaches phones with the next whole list.

Both lists are one module, `codes.js` (`keptCodeList`): the download, the `since` window, the daily whole list, the code index and forgetting are written once; `materials.js` and `products.js` say only where the list comes from, who may keep it and a row's own codes by their Dutch name (`ownCodes`); the suppliers' article numbers and `matched_on` are the module's, as `ScannedCode::matchedOn` does them on the server. A row is kept under `item`. Version 3 of the database added the `products` table and cleared the materials of version 2, which kept a row under `material`, so phones take the whole list again.

The product list (`OfflineProducts`, `GET /offline/products`) is for whoever may scan (`ScannerPolicy`): the products they may see plus those their open tasks deliver, each with `can_open`, and beside it in `meta` the deliveries themselves (`ProductDeliveries`: open, not cancelled tasks on the open werkbonnen they are planned for, that they see, with the product ids each delivers, a bundle's parts included). The deliveries come whole every time: planning changes them without a date on any product. A product that becomes visible through a new machine has no new date either, and arrives with the next whole list. The scanner behind the plus button asks the server (`GET /scan/lookup`, `ScanController`) and uses the phone's list only when the server cannot be reached. A task is opened by its werkbon's address with `#taak-<id>`: the kept page is found by path and query, so the hash does not get in the way, and `TaskInstancesWidget` opens that task.

The service worker opens the database without a version number and closes it after each read, so a new version made by the app is never held up by it. A tab still running older code can hold it up: `openDb` then gives up after three seconds and the app works without the phone's storage until that tab is gone. A new version needs an `oldVersion` step in `openDb`, never a fresh `createObjectStore` for a table that exists.

The reader is the phone's own where it has one (Chrome on Android), and otherwise `barcode-detector` with the WebAssembly build of `zxing-wasm`, served from our own build (`barcodeDetector.js`). `zxing-wasm` is pinned to the exact version `barcode-detector` was built against: update the two together, or the code loads a `.wasm` it does not fit.

## Material lines

Booking, changing and removing a material line, on the werkbon and on a task, catalogue material or free line, are twelve entries in `OFFLINE_ROUTES` (`materialLineRoutes`). While they wait, `page()` puts the line in the owner's own list (`materials`, `freeform_materials` on the werkbon or task record) and in the werkbon page's `combinedMaterials` / `combinedFreeformMaterials`, a task's line with `task_instance_id` and `task_label` as the server sets them. The line's id is the save's `temp_id`.

A booking sends only the material's id. Its name, code and unit come from the route's `about(params)`, asked once when the save is kept: from the list on the phone, or from the page. It is kept on the save as `entry.about`.

Changing a line whose booking still waits changes that booking (`enqueue`): the server never saw the temporary id, so a second save naming it would be refused. Removing it throws the booking away, as for anything made offline. The four booking routes answer a JSON request with the new line's id and the message (`Controller::created`), so the outbox can put the real id in place of the temporary one in what still waits; a screen still gets its redirect. A save about a line whose booking is still in the outbox waits behind it, also with internet, and a screen that still shows the temporary id after the booking arrived sends to the real one (`withRealIds`). Throwing a booking away throws away what waits behind it. A change or removal of a line that does not exist is refused (`MateriableService::lineOf`), never answered with a success that changed nothing.

The count in stock stays as it was on the phone: others book from the same stock, so only the server knows it (`stock` in the test's `SERVER_ONLY`).

A booking takes from the van of the mechanic who books it first, then from the warehouse (`VanStock`, called by `MateriableService`). The line remembers which van and how much came out of it (`materiables.vehicle_id`, `from_vehicle`), so a lower count or a removed line gives it back to the same van. A booking sent later is booked by the person who made it, so it also takes from their van. Loading and unloading with the scanner needs internet: the scanner says so and sends nothing.

Without internet the material field searches the list on the phone by name and code (`useComboSearch`'s `whenUnreachable`, `searchMaterials`).

## The week in the planner

The planner page itself is kept like a werkbon (`/planner` in `KEPT_PAGES`, first in `OfflineDay`'s pages), and the page the app starts with without internet offers it above the werkbonnen. The phone planner asks `/api/events?start=…&end=…` for a week, at the address `eventsAddress()` in `usePlannerEvents` builds. `day.js` asks the same addresses (`plannerWeeks`) for this week and the next, so both are kept under the address the planner will ask without internet. Those are the weeks a mechanic can open on the phone (`isReachable`). Any other week is there only if it was opened with internet in the last three days. When the week asked for is not there (the planner reopens on the week it was left on), `usePlannerEvents` calls `onUnreachable`, and the phone planner goes to the week that was on screen, otherwise to the kept week nearest to today (at most four weeks away), with an amber notification that names both weeks. Only today's werkbonnen are downloaded in advance; an appointment later in the week opens its werkbon only if it was opened before. Times signed and appointments started or finished without internet show in the list: the week list keeps a person's row in `executing_users[].pivot` (`appointmentsIn` in `routes.js`).

## The server leads: OfflineMatchesServerTest

A stored copy is changed the way the server would have changed it, so `routes.js` depends on the names in the controllers' props and answers, and on what each screen sends. A controller that renames `serviceOrder.remarks` would not break any save: it is sent later to the same controller. It would break what the mechanic sees while the save waits, silently.

`OfflineMatchesServerTest` makes every save twice, on a werkbon with one of everything:

1. On the server, for real, sent as the phone sends it later (with `X-Offline-Save`), between opening every kept page and answer before and after.
2. On the phone: the test hands the pages and answers from before to `__tests__/replay.spec.js`, which puts the save in the outbox (`enqueue`) and lays it over them (`overlayPage`, `overlayResponse`), as the phone does without internet. Only IndexedDB, the login and the network are stand-ins.

Then the two are compared as JSON, field by field, on every page and answer. Records that were there are paired by id; records the save made, in order, as the phone gives them an id of its own. On those the phone may leave out what the server adds (a full user record), but not have a field the server does not. A value counts as the same as a screen would read it: `1` and `true`, `'5'` and `5`, one moment written two ways. What only the server can know (when it stored something, the activity trail, the menu's counts, a machine's next service date) is listed by name in `SERVER_ONLY`, with the reason; the phone's markers (`offline`, `local_url`) in `PHONE_ONLY`. Where a route has an `answer`, it is compared with the server's answer to the same save.

The test fails for a route in `OFFLINE_ROUTES` without a save in its `saves()`, for a save the phone does not keep, and when its `KEPT_PAGES` and `KEPT_ANSWERS` are not the phone's `KEPT_PAGES` and `KEPT_RESPONSES`. Running it needs `node_modules` (it starts vitest); `replay.spec.js` is skipped in a plain `npx vitest` run.

## Making another screen work offline

1. Add its address to `KEPT_PAGES` in `routes.js`, and to `KEPT_RESPONSES` the addresses it fetches with axios. `OfflineMatchesServerTest` then asks for the same lists in its `KEPT_PAGES` and `KEPT_ANSWERS`; give its werkbon what the page needs to show.
2. Add a `OFFLINE_ROUTES` entry for every save it makes, with a `page` function that changes the props the way the server's next page would; add `response` if an axios answer holds the record differently, and `answer` if the screen reads the server's answer to the save.
3. If a record kind sits under a new prop name, add the name to `RECORD_KEYS` in `records.js`.
4. Add each save to `saves()` in `OfflineMatchesServerTest`, sent exactly as the screen sends it, and run the test. Every difference it lists is something the mechanic would see wrong until the save arrives.
5. If the screen should be on the phone before it is opened, list it in `OfflineDay::for`.
6. Saves that stamp "now" read `app(OfflineContext::class)->now()` (see `EventExecutionController::transition`). That includes a date a rule counts by: a photo sent the next morning is attached with `created_at` set to when it was taken (`ImageController::store`), or `DailyPhotos` counts it for the wrong day and refuses the times signed after it.
7. A save that makes a record the mechanic can change or remove again offline answers the new id when the request asks for JSON: `return $this->created($request, $record->id, 'message')` (`Controller::created`), as the four material bookings do. The phone shows the record under a temporary id; a later save about it waits in the outbox until the save that makes it has gone, and then goes to the real id. Without the id the later save goes to `.../offline-…` and the server refuses it.

Nothing in the screen itself changes. Don't write IndexedDB code anywhere else.

## Known limits

- Locally (`APP_ENV=local`) the service worker is not registered, so starting the app without internet and offline photos only work in a build. To check them locally, copy `resources/service-worker.js` to `public/service-worker.js`, register it from the console, and in Playwright set `PW_EXPERIMENTAL_SERVICE_WORKER_NETWORK_EVENTS=1` so `context.route` can cut off the worker's requests too.
- A temporary id (`offline-…`) is only replaced by the real one when the server's answer contains an `id`: a remark (the sender asks for JSON, and both remark routes answer it), and the material bookings (`Controller::created`). Removing something made offline while its save still waits takes the save out instead. A save that makes something and answers without an id leaves a later save about it on the temporary id, and the server refuses that one.
- A material line that waits shows no price unless the page already had that material's price (the list on the phone holds none). The price comes with the server's page once the save is sent.
