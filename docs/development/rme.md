# RME: keuringen of meetmiddelen to the RDW

Customers who keur meetmiddelen for APK garages (an "onderzoeksgerechtigde", OG)
must report every approval to the RDW's Register Meetmiddelen (RME) within ten
working days. The `rme` module does that, by one of two ways the customer picks
under RME → Instellingen:

-   **WEBREB**, the RDW's file exchange. Source: RDW manual *2 B 0279d, Handleiding
    RME WEBREB*, version 3.3 (1 May 2025).
-   **The RME-API**, a JSON interface. Source: *RME api aansluitdocument
    onderzoekgerechtigden*, version 1.2.2.

## What RME takes

The same two processes either way:

| Process | WEBREB | RME-API | When |
|---|---|---|---|
| Registreren meetmiddel | proc-ident 2312, record type 2 | `POST api/NieuwMeetmiddel` | the meetmiddel is not in RME yet |
| Opvoeren keuringsresultaat | proc-ident 2317, record type 3 | `POST api/HerkeuringMeetmiddel` | RME already knows it |

They do not ask quite the same:

| | WEBREB | RME-API |
|---|---|---|
| Owner | KI-nummer (`AB12C34`) | `BedrijfsNummerEh`, the RDW bedrijfsnummer (5 digits) |
| Part of a combined meetmiddel | serial + `-n` | `SerieNummer` and `VolgNummer` (0–99999) apart |
| Keurmeester | name as in the NMi recognition (30) | `KeurmeesterId` (7, like `KM-012`) |
| NMi-certificaatnummer | 40, free text | `CertificaatId`, 20, digits and capitals only |
| Type | 30, free text | 30, digits and capitals only |
| Merk | 30, free text | 30, in capitals |
| Soort meetmiddel | yes | not asked |
| Result asks for | merk, type, serie, vervaldatum, technicus | the whole meetmiddel again, plus keurmeester-ID and vervaldatum |
| Remark | 50 | 100 |

**WEBREB**: one fixed-width ASCII file per process (chapter 11). A lead record
(`1` + count in 5 digits); text left-aligned and space-filled; free text only
`A-Z a-z 0-9 space ( ) - , . ' _ *`. RME answers per file the next working day:
a verwerkingsverslag `REG_P<ident>_<verwerkingscode>_<n>` (per meetmiddel merk,
type, serie, resultaatcode 0/1, foutmelding) or a foutverslag `FOUT_P<ident>_...`
that rejects the whole file. A fetched answer is confirmed so it is not offered again.

**RME-API**: one keuring per call, answered at once: 200 `{"resultaat":"Geaccepteerd"}`,
400 `{"resultaat":"Afgewezen","melding":[{"omschrijving":...}]}`. Log in first with
`POST api/login` `{certificaat, wachtwoord}` (the PKCS#12 and its password, both
Base64 URL-safe); the token lasts `geldigheidMinuten` (10 in production, 30 on
acceptance), a 401 means log in again. `api/hello` returns the token's claims,
among them `BEDRYF-NR`. Hosts: `rme-api.rdw.nl`, acceptance `rme-api.gatrdw.nl`.

## Layers

No piece of logic exists twice. Everything both ways share is written once; the
route is chosen only where the RDW really differs, and there it is one class per way.

| Layer | Where | Same for both? |
|---|---|---|
| Queue | `RmeQueue`, `Listeners/Rme/QueueKeuringForRme` | yes |
| Record | `RecordBuilder` → `Data/RmeRecord` | yes: every fact either way asks for, gathered once |
| What a way asks | `RmeGateway::rules()` → `Data/FieldRule` | **no**: the only place the field lists, widths, patterns and paths differ |
| Holding back | `RecordCheck` (with `FieldRule::problem`, `RecordFields` for labels and missing-messages) | yes: checks a record against the rules it is handed |
| Batching | `Batcher` | yes: hands the record to the gateway, writes what went |
| Answers | `ReportApplier`, `Data/Report`, `Data/RecordOutcome`, `Sheets` | yes: a WEBREB report and an API answer are both a `Report` |
| Round | `Exchange` | yes |
| Picking a way | `Gateways` | the only place that chooses: `for()`, `type()`, `max()`, `manual()` |
| WEBREB | `Webreb/WebrebGateway`, `FixedWidthFile`, `ReportParser`, `Transport` (`HttpTransport`, `ManualTransport`) | the file format, the screens |
| RME-API | `Api/ApiGateway`, `Api/ApiClient` | JSON per keuring, the login and token |
| Certificate | `Certificates/ClientCertificate` | yes: PKCS#12 (also legacy RC2-40) or PEM; `pkcs12()` gives the bytes the API logs in with |

A `FieldRule` names a field of `RmeRecord`, its width, whether it is required, a
pattern with its message, how to read it (WEBREB reads the serial as
`Identity::fullSerial()`, with the volgnummer) and how to write it (WEBREB strips
accents, the API capitalises), and for the API the JSON path. `RecordCheck` holds a
keuring with the first problem, so a keuring that cannot go the chosen way waits
with a reason instead of being refused by the RDW. `FixedWidthFile` and
`ApiGateway::payload()` then write exactly the values the check passed.

The blocks take their limits from the same rules (`Gateways::max()`), so a field
that is too long for the chosen way is refused when it is typed.

A third way is another `RmeGateway` with its own `rules()`, one entry in
`Gateways::TYPES`, and its labels; nothing else changes.

## Sending

`Batcher::send()` hands the records of one process to the gateway, which returns a
`Delivery`: what went (`sent`, the first n records), its contents, whether it was
delivered, an `answer` (a `Report`, when it came at once) and an `interruption`
(when it stopped halfway). The batch and its submissions are written for what went;
then the answer is applied; then the interruption is thrown. So nothing that
reached RME is sent twice, and nothing that did not is lost.

-   WEBREB sends a whole file or nothing. The answer is collected the next round.
-   The RME-API posts each record. A refusal of one keuring (400) is an outcome in
    the answer, not an error. An error that stops the round (RME unreachable, the
    certificate refused) is thrown at once when nothing went yet, and otherwise
    becomes the interruption after the ones that did. Its `RmeBatch` holds the
    messages as they went with each answer (`{verzonden, antwoord}`), named
    `RME-API_<endpoint>_<reference>.json`.

`Exchange` keeps the last error on the settings, shown on the RME page.

## The manual override (WEBREB only)

Not the normal course, only for when the automatic way is stuck.
`Gateways::manual()` gives a `WebrebGateway` with `ManualTransport`, which delivers
nothing: `POST /rme/manual` makes the day's files as batches with status *ready*.
Someone downloads and sends them in WEBREB, marks them sent
(`POST /rme/batches/{id}/sent`), and uploads RME's answer the next day
(`POST /rme/reports`, read by the same `ReportParser`, applied by the same
`ReportApplier`). A later automatic round fetches the same answer again; it is
deduplicated by remote name and only then confirmed at WEBREB. With the RME-API
chosen, `manual()` refuses: there are no files to hand over.

## Not tried against the RDW

-   `HttpTransport` follows the WEBREB screens of the manual: links by their text,
    form fields by the label beside them. It has only run against a fake WEBREB
    built from the manual's screenshots.
-   `ApiClient` has only run against faked answers. Unsure from the document: whether
    the Base64 URL-safe login values keep their `=` padding (sent without), whether
    the JSON keys are matched case-sensitively (sent as in the examples, PascalCase),
    and whether a type with a space is truly refused (the validation table says
    digits and capitals only, so such a keuring is held).

Try both on acceptance with a real certificate before a customer relies on them.

## Flow

1. `ServiceJobCompleted` → `QueueKeuringForRme` → an `RmeSubmission` *pending*, with
   `due_on` ten RME working days ahead (`WorkingDays`). Reopened, or an outcome not
   in `trigger_outcomes`, and still waiting → removed.
2. Daily at 09:15 (Amsterdam) on RME working days, `RmeExchangeJob` per tenant with
   the module, or the button: `Exchange::run()`.
   1. `collect()` answers (WEBREB only), `ReportApplier::apply()` each, then
      `acknowledge()`. Stored before confirmed, deduplicated by remote name.
   2. `Batcher` builds every waiting submission. The process is decided now: a
      machine with `rme_assets.registered_on` gets a result, one with a registration
      still in flight waits, the rest are registered. A record the chosen way cannot
      take → *held* with the reason.
   3. One `send()` per process, written as above.
3. An answer: each *sent* submission in the batch is matched by merk/type/serie
   (with the volgnummer) → *accepted* (registers the machine for a registration) or
   *rejected* with RME's message. A file rejected whole rejects every one in it.
   `RmeSubmissionAccepted` / `RmeSubmissionRejected` say so. An answer that is not
   all good also raises `RmeReportFoundErrors` for the notification `rme.report_errors`.

## Signals

Every step of a keuring is a named signal on the machine, with the submission
itself, its customer and werkbon as context (`RmeSubmissionSignal`, which also
records the status from and to, read by `ReadsStatusBefore`):
`RmeSubmissionQueued`, `-Held` (only when the reason changes, not every
round), `-Sent` (with the way it went), `-Exported` (a manual WEBREB file),
`-Accepted`, `-Rejected`, `-Retried` and `-Dropped`. `RmeQueue` raises the queue's
own, `Batcher` what it sends or holds (inside `Signals::asBatch`), `ReportApplier`
the answers. `RmeRegistrationMarked` is the "Staat in RME" switch.

Every step of a file is told on the file (`RmeBatchSignal`, status from and to):
`RmeBatchSent` (by Lavoro, or `markSent` by hand), `RmeBatchExported` (made for
WEBREB by hand) and `RmeBatchAnswered` (a report applied to it, with its summary).

The RME page opens either history in a drawer (`Components/Rme/RmeHistoryDrawer.vue`)
from `?keuring=<id>` or `?bestand=<id>`, so a link opens it too: the controller's
`history` prop gives the facts, the keuringen of a file, and the record's own
activities. Processed keuringen are all listed, 25 a page, searchable by serial
number, customer or werkbon number (`RmeIndexRequest`); files 20 a page.

`RmeSetting` has a timeline of its own (Instellingen → Tijdlijn): its columns
through `RecordsHistory`, `RmeTechnician`'s on it and on the user, and
`RmeCertificateUploaded` / `-Removed`, which name the certificate's holder and
validity, never the file or its password.

## Fields on the product, customer and machine pages

Module blocks (`Domain/ModuleFields`): `Blocks/RmeProductBlock` (soort meetmiddel,
NMi number), `RmeCustomerBlock` (KI-nummer and bedrijfsnummer; the row goes when both
are empty) and `RmeAssetBlock` (in RME or not, first inspection, own NMi number,
volgnummer, remark; only on machines of a meetmiddel product). They reach the pages
in the shared `moduleBlocks` prop, `Components/ModuleBlocks.vue` draws them, every
field saves through `PUT /module-fields/{block}/{record}`. No page knows RME exists.

## The assistant

The assistant reads and does what the screens let the person read and do, here as
anywhere. Every RME model has `RmePolicy` (`RmePolicy::MODELS`, registered in
`AppServiceProvider`): `viewAny` is the module plus `rme.read` or `rme.manage`, the
rule of the RME page. What only the settings page shows (the connection, the
outcomes, the certificate's holder and validity, the keurmeesters' names and IDs)
is gated by `rme.manage` through `$activity_permissions`, for the read and for the
history alike; the certificate's own signals require it too. Each has a noun in
`RecordKinds::NOUNS` (`rme-melding`, `rme-bestand`, `rme-verslag`,
`rme-klantgegevens`, ...), labels for its columns and a `historyLabel()`;
`RmeSubmission` and `RmeBatch` have a `#[Concept]` that explains the status codes. Their history is searchable (`SearchActivityTool::SUBJECTS`).
Reading a klant, product or machine also gives its module blocks as the page shows
them (`RecordReader`, through `ModuleBlocks::for`). Every button is a route with a
form request, so `perform_action` runs it; `files` passes a file from the chat, as
the upload of RME's report. The certificate stays on the screen: its password is
never taken from a chat.

## Sheets

Under Bestanden every batch and answer opens in the spreadsheet viewer
(`Components/UI/SpreadsheetViewerOverlay.vue`), from `/rme/batches/{id}/sheet` and
`/rme/reports/{id}/sheet`: an .xlsx written by `SheetWriter` and `XlsxDownload`.
`Sheets` builds it from what was stored, not from a format: a batch from the rules
of the way it went (`Gateways::type($batch->gateway)::rules()`), each field written
as it was sent, with RME's answer per keuring; an answer from
`rme_reports.outcomes`. A notification's `/rme?report=<id>` opens that answer in the viewer.

## Notifications

`UserNotificationType::rme_report_errors` (`rme.report_errors`) is subscribable only
for customers with the module (`module()`/`available()`), and needs `rme.read`. The
signal words its own notification (`WordsItsNotification`); `RmeReport` says where
clicking it lands (`LinkedFromNotifications`: `/rme?report=<id>`). An API round with
refusals is a `Report` with errors too, so the same notification covers it.

## Tables, only for customers with the module

`database/migrations/modules/rme/`, created by `ModuleSchemas` when the module is
switched on and brought forward at every deploy by `tenants:migrate-modules`. All
tables start with `rme_`; nothing outside the module refers to them. Models live in
`app/Models/Rme/`.

| Table | |
|---|---|
| `rme_settings` | one row: gateway (`webreb` or `api`), environment (`production`/`acceptance`), reported outcomes, last exchange and its error |
| `rme_certificates` | the uploaded file (base64) and password, both `encrypted`; subject, issuer, validity |
| `rme_products` | product → soort meetmiddel, NMi-certificaatnummer |
| `rme_customers` | customer → KI-nummer, bedrijfsnummer |
| `rme_assets` | machine → registered on/via, first inspection, own NMi number, volgnummer, remark |
| `rme_technicians` | user → name as in the NMi recognition, keurmeester-ID |
| `rme_batches` | one file or API round: process, gateway, reference, contents, status (`ready` only by hand) |
| `rme_submissions` | one keuring on its way, with the record as sent and RME's answer |
| `rme_reports` | each answer as received, with what it said per meetmiddel and a summary |

Rights `rme.read` and `rme.manage` are seeded by the module's own migration and have
central seat rules (office only).
