# The assistant's read layer

The assistant reads what the person asking may read, through the same rules the
screens use. Nothing about access is decided in the assistant: it asks the
policies and uses the models' own visibility scopes.

## Who may read what

Every model a person can open somewhere has a policy with two read methods:

- `viewAny(User $user): bool` — may this person read records of this kind at all;
  which ones is the scope's business.
- `view(User $user, Model $record): bool` — may this person open this one record.
- `list(User $user): bool`, only where the overview page is stricter than
  reading: a monteur may read the machines on his own werkbonnen but not open
  the machine overview. Without `list`, the overview page's rule is `viewAny`.
  The assistant only links to an overview page the person may open.

A policy without `view` has `viewAny` plus the scope as its whole rule.

Some records open without any permission, by design, because the person is
there to do the work. Whoever is planned for a werkbon (uitvoerder on it, or on
one of its afspraken that is not cancelled: `ServiceOrder::scopeAssignedTo`)
opens that werkbon and its keuringen. While the werkbon is open
(`ServiceOrder::scopeWorkedOnBy`) they also open the keuringen's machines, and
open and edit its storingen (`TicketPolicy::worksOn`). Adding a keuring still
takes the right to read machines. Whoever sees a machine sees its product. A
record opens with its photos and with the project photos shared to it
(`HangsOffARecord`); there is no right to see photos of its own.

When `view` depends on the record (own records only, through a werkbon, not the
super admin), the model has `scopeVisibleTo(Builder $query, User $user)` that
selects exactly the records `view` allows, and `view` is written as
`Model::visibleTo($user)->whereKey($record->getKey())->exists()` or an
equivalent that provably agrees. The overview page uses the same scope. A rule
never lives in a controller or a view.

The read Form Requests call `$this->user()->can('list' or 'viewAny', Model::class)` (or
`can('view', $record)`), never `hasPermission` directly.

## What is readable

`App\Domain\Assistant\Reading\RecordKinds` lists the kinds: every kind in
`RecordKinds::NOUNS` whose policy has `viewAny` is readable, except the ones in
`RecordKinds::UNREADABLE` with a reason (credentials, sessions, the assistant's
own records, ...).

Who reads a readable kind (`RecordKinds::mayRead`): `view` is not always within
`viewAny` — a monteur with only `customer.read` opens the werkbon and the
afspraak he is assigned to. So a kind with a visibility scope
(`RecordKinds::hasVisibilityScope`, the one check for it, also used by
`HangsOffARecord`) is open to anyone and the scope decides the rows; `viewAny`
alone gates a kind without one. That is only safe while every scope gives
nothing to somebody without any rights, which `ReadLayerLeakTest` holds for
every kind. The overview link (`mayList`) stays `list`, or `viewAny`. The kinds
offered by name when the model asks for an unknown one are the `viewAny` ones. Each kind has one Dutch noun (`werkbon`, `klant`, ...), the
same one the history search and the page context use — `RecordKinds` is the one
place those nouns live. A new policy therefore needs its model's noun in
`NOUNS`, or a line in `UNREADABLE`.

`tests/Feature/Assistant/ReadLayerCoverageTest` fails when a model with a policy
is neither readable nor excluded with a reason. It finds those models by
loading every file in `app/Models` and its folders, so a module's models
(`app/Models/Rme`) are held to it like any other; at runtime only `NOUNS` is
walked. A module's kinds are readable only for a customer with the module: their
policy's `viewAny` asks for it, as the module's pages do.

Reading one record also gives what a branch module adds to its page, under
`module`: per block its fields and values, exactly `ModuleBlocks::for` as the page
draws them, and whether this person may change them (through `perform_action`
`module-fields.update`).

`RecordKinds::SCREENS` is the one list of the pages the assistant knows, by
path: the kind each shows, how the page context names it, whether
`/<path>/<id>` is one record's page, and whether the overview takes a filter.

## Which fields

A record is returned with its attributes minus `$hidden`, minus every field in
the model's `$activity_permissions` the person lacks the permission for, with
foreign keys named through `$activity_relations`. These are the same maps the
timeline uses, so the timeline and the assistant never disagree about a field.

Two refinements, both in `App\Domain\Assistant\Reading\Fields`:

- `password`/`remember_token` and anything cast `encrypted` (also through
  Eloquent's `AsEncrypted*` casts) is never read, whatever permission someone
  holds.
- Otherwise a column in `$activity_permissions` is decided by that permission
  alone, also when the model lists it in `$hidden`: `$hidden` only keeps it out
  of JSON that travels to pages without the check (a werkbon's
  `financial_comments`). Every other hidden column is never read.
- Only an `$activity_relations` entry whose first element is a relation of the
  model names a record. An amount in euros is the one `$activity_formats` gives
  `[Money::class, 'euros']`; a spreadsheet writes it as an amount.

`tests/Feature/Assistant/ReadLayerLeakTest` makes rows of every readable kind
(through its factory, or through the record it hangs off) and holds each to: no
scope and no `viewAny` → refused; for everyone `mayRead` lets in, the count and
the record reader give exactly the rows `view` allows (or `viewAny` where the
policy has no `view`), compared on the rows it made; nobody without rights gets
a row, a record or an entry of history of any kind; a gated field → absent
without the permission; MajorLabel's account and role are neither counted nor
grouped. A readable kind it never compared fails the run.
`ReadLayerParityTest` holds the cases where the first version took away what
the history search gave before, or gave beyond what the screens show.

## History

`search_activity` returns an entry when it hangs off a record the person may
read, by the same `mayRead` and scope. Where the scope keeps nothing from this
person (`RecordKinds::narrowsFor` is false: it adds no condition), every entry of
the kind is theirs, also of a record deleted for good — "wie heeft klant X
verwijderd?". Where it narrows, the entries of the records it lets through
(soft-deleted ones included); a record no longer in the table is past any scope,
so its history is only for whoever has the right to every record of the kind.
The roles' history is read by whoever may hand out roles (`RolePolicy::viewAny`
takes `user.assign_roles`); the roles screen itself stays behind the admin
middleware. Whoever may see every storing on the overview (`ticket.see_all`)
reads every storing too.

## The read tool

`read_records` takes a kind and one of:

- `id` — one record, if `view` allows it.
- `where` — conditions (below), answered as a count, optionally `sum` of one
  numeric field, optionally grouped by one field, computed in the database over
  every visible matching record. Never a list of rows in the chat; ten matches or
  fewer come back as `records` with their number, their name as the timeline
  gives it (`historyLabel`: a machine is its product and serial) and the
  customer they belong to, so the answer can say which machine rather than
  which number.
- `link: true` with `where` — a link to the kind's overview page showing exactly
  those records (below), plus the count.

`id` together with `where`, `sum`, `group` or `link` is refused rather than half
answered. The result speaks Dutch, like the tool: `soort`, `aantal`,
`totaal_<veld>`, `groepen`, `records`, `velden`, `namen`, `link`, `samenvatting`. A kind the
assistant never reads (a koppeling, an instelling) is explained, not answered
with "no rights"; an unknown kind or relation is answered with the ones this
person may read.

## Spreadsheets

`make_spreadsheet` takes a `title` and `sheets`, up to ten. A sheet has the same
`kind` and `where` as `read_records`, plus `columns` (a list of fields), optional
`labels` (field => header), `offer` (fields to offer unticked), `sort` (a field
of the kind, or `relation.field` through a belongs-to such as `customer.name`,
read through that kind's visibility: a customer the person may not see sorts as
having no name), `descending`, `split_by` (a field: one worksheet per value, at most
30, named after the value, a foreign key by its name), `title` and `details`
(records under each row, below). A column is:

- a field of the kind (`order_date`); a foreign key named in
  `$activity_relations` comes back as that name, a field with the
  `[Money::class, 'euros']` formatter as an amount, a date as `dd-mm-yyyy`;
- `relation.field`, one level deep; a relation to many gives every value in one
  cell (`executingUsers.name`); a record's `name` or `title` is headed after the
  record ("Fase", "Medewerkers");
- a state (below), as its value per record;
- `relation.relation.name`, two levels deep, only where the first related kind
  has a foreign key named by exactly that: `product.brand.name` is read as
  `product.brand_id`, which already comes back as the brand's name. Anything
  further away is refused with the way round it: a sheet of a nearer kind, or
  `details`;
- a relation to many on its own (`events`): how many there are;
- a measure (below).

`App\Domain\Assistant\Reading\Columns` checks every field through `Fields` and
every relation through `Fields::relation`, and loads related records and counts
through `RecordKinds::constrain`, so a column holds exactly what `read_records`
would let this person read. `Sheet` is one worksheet: the conditions, the
columns, the order, the split, made from what the model sent (`fromInput`) and
again from what was kept (`fromStored`) by the same checks. The model gets the
count, the headers, the columns it can still offer and the first three rows; the
rows themselves never go into the chat.

The box shows the proposal as a card (`AssistantSpreadsheetCard`): the chosen
columns ticked, the labelled fields of the kind and the model's `offer` one click
away. Ticking and unticking changes nothing on the server; the download sends the
ticked fields (`columns[<sheet>][<n>]`) and the file is built from them, through the
same checks.

What is stored (`assistant_spreadsheets`, tenant table) is the request, not the
file: the title and the sheets. The file is made when it is downloaded
(`GET /assistant/spreadsheets/{uuid}`), compiled again with the downloader's
rights, so it never holds a row or a field they may no longer read; a condition
or column now closed to them is a refusal, not a file with the column left out.
Only the person it was made for may download it (`AssistantPolicy::download`).
The tool result carries only the uuid, never a path: a link written into the
answer would be followed as a page and close the box. `TurnWatcher` passes it to
the box; a later file with the same title about the same kind of records in the
same turn replaces the earlier card (the model correcting itself). The downloads of a turn are kept
on `assistant_questions` so a reopened conversation has them. At most
`assistant.spreadsheet_max_rows` rows (5000) per file, over all its worksheets.
Pruned with the filters (`PruneAssistantFiltersJob`, `assistant:prune`).

### Records under each row

A sheet may carry `details`: `relation` (a relation of the kind to many),
`columns`, and optionally `where`, `labels`, `offer`, `sort` and `descending`, all
read as for a sheet but of the related kind (`SheetDetails`). The relation must
lead to a kind this person may read (`Fields::relation`), and the details are
loaded through a subquery of that kind's own `Conditions::query`, so the
relation cannot reach past its visibility or past `where`. That subquery runs
over every record of the kind, so its `where` takes no measure, as under `has`
and `count` (`Conditions::measuresAny`). A `where` in `details` also narrows the
rows to those that have such details (`{"has": <relation>, "where": ...}` added to
the sheet's own `where`): "per klant de machines zonder serienummer eronder" is
not 600 klanten of which 590 say "geen machines". `keep_empty: true` keeps every
row. At most `SheetDetails::MAX_PER_RECORD`
(200) per row; a row with more says so, and so does a row with none.

`SheetWriter::grouped` writes it: every record on a coloured band, under it the
details one column in with a header of their own, then an empty line;
`SheetWriter::linesFor` is the one place that knows how many lines that takes.
The records are read a hundred at a time, and reading stops when the file is
full. A record whose lines would not fit any more is left out whole, and a tab
that had to stop uses up the file, so no later tab fills the gap. When the file
is offered, `Sheet::lines` counts the details per record in one query, and the
model is told when not everything fits. Such a worksheet gets no autofilter,
since filtering would pull details away from their record. The model's preview
has the first details of each row under `eronder`. The card shows their columns
as a second row of chips, sent as `details[<sheet>][<n>]`.

`EventAssignment` (kind `inzet`) is what hours per monteur per werkbon need: one
monteur planned on one appointment, a row of `userables` read as a record, with
the planned hours from the moment someone is planned and the worked hours once
registered (`AppointmentHours::ofMember`, the same lines the project export
prints). A registration (`EventUserExecution`) only exists once a monteur fills
in their times. `ServiceOrder::assignments` and `Event::assignments` lead to it.
Both are seen by whoever sees the appointment (`SeenThroughItsAppointment`), and
an assignment goes through `user()`, so `HidesSuperAdmins` keeps MajorLabel's
account out of it.

A value stored as a data URL (a signature) is never read out: `RecordReader` and
the spreadsheet show `(afbeelding)` or `(bestand)` instead (`Fields::withoutFileData`).

## Measures

A measure is a fact about a record that is not a column but is worked out from
what hangs off it, by the application's own code: a werkbon's `planned_hours` is
`AppointmentHours` summed over every monteur on every appointment, as the project
page sums it. A model declares them in `assistantMeasures()` (name => `Measure`
with a label, a one-line explanation, the relations to load and the value), and
from then on they are fields everywhere in the read layer without a tool being
touched:

- `where` (`{"field":"planned_hours","op":">","value":4}`): applied after every
  other condition, over at most 2000 records, each worked out on its own;
- `sum`, also per group (`group` by a column, `sum` a measure: the hours per
  monteur), a spreadsheet column, and the record `read_records` returns by id;
- the overview of what the system keeps, sent with every question
  (`Catalogue`), lists every measure, so the model knows it exists.

Not as the field to group by, not `sort`, not through a relation. The first relation of every path
is loaded through its kind's visibility, so a measure counts only what this
person may see. A measure with a `permission` is closed like a gated column.

## States

A state is what a record is in that no column holds, but the model already has a
scope for: a contract is `actief` when `active()` says so. People ask by the
state ("klanten zonder lopend contract"), and given only columns the model
rebuilt it from end dates and counted 155 klanten where there were 61. A model
declares its states in `assistantStates()` (name => `State`, each value with the
scope that selects it and the other words people use for it; `State::yesNo` for
one that is or is not, its "nee" being every record "ja" does not select). From
then on a state is a field everywhere: `where`, `group` (each value counted by
its own scope), a spreadsheet column, the record read by id, the catalogue.

Applied as `whereIn(key, <the scope>)` or `whereNotIn`, never by turning the
scope around, so `not` and `!=` are its exact opposite whatever NULLs the scope
meets. `ReadLayerUnderstandingTest` checks that every state declared puts every
record in exactly one value.

Declared today: werkbon `afgesloten`, `ongepland`, `af_te_sluiten`; machine
`aan_te_vullen`, `onder_contract`, `onderhoud_verlopen`; onderhoudscontract
`status`; project `lopend`; offerte `open`; inzet `uren_te_schrijven` (the
afspraak is over and went ahead, and this monteur has no start and end on it);
afspraak `verloop` (`geweest`, `bezig`, `komend`, `geannuleerd`, by the clock,
because hardly anybody sets an afspraak to Afgerond). A new state is a scope the screens
already use; one written only for the assistant is a second copy of a rule.

## When a result looks wrong

`Diagnosis` puts `let_op` next to a result of `read_records` and of every sheet of
`make_spreadsheet`, from the numbers only:

- nothing found under more than one condition: how many there are with each
  condition left out, so the one that let nothing through shows;
- nothing found on a text field: the values it does hold, most used first (or
  that nothing is like it, where every value is unique); on a date or number:
  from where to where it runs;
- everything found: that the conditions leave nothing out;
- a comparison on a column of the kind that some of the records leave empty:
  how many, and whether they fall out (`<`, `>`) or count in (`!=`, `not`);
- nothing found because the person may see none of the kind, or none of the
  kind a `has` or `count` looks through: that it is not visible, which is a
  different answer from "there are none" (a planner without the right to read
  colleagues was told "0 medewerkers" and said nobody had that name).

Inside a `has` or `count` through medewerkers, somebody who may not read
colleagues still matches themselves (`Conditions::throughVisible`): a monteur's
"mijn afspraken" through the monteurs of an afspraak found nothing at all, and
matching only yourself gives nothing away. Reading medewerkers as a kind stays
closed to them.

A word without a kind is looked for everywhere at once: `{"text": "subsidie"}`
is a condition like any other (every word in one of the kind's text fields,
`Fields::searchable()`, derived from the column types minus e-mail, phone, keys
and codes), and `search_everywhere` runs it over every kind the person may read
(`TextSearch`), with per kind how many, the first three and the record each
hangs off. A `like` or `text` condition that finds nothing says in `let_op`
which other kinds do hold the word. "Is de subsidie al aangevraagd" was searched
in five kinds and not the mijlpalen it was in.

`group` with `members: true` also names who is in each group, at most ten per
group and sixty in all, from the same query as the counts. `sort` (a field of
the kind itself, `-` for high to low, records without a value last) with
`limit` gives the records in that order, so "het duurste product" is one record.
Every result carries `vorm`: the shape of the answer it supports, said where a
small model reads it last.

A policy with `seeNames` makes a kind readable by name only
(`RecordKinds::namesOnly`): id and name, and `Fields` refuses every other
column. Colleagues' names go to whoever may open the planner, which sends them
anyway (`UserPolicy`); merk and productsoort to whoever sees machines or
products, fase to whoever sees werkbonnen, afspraaktype to whoever sees
afspraken or werkbonnen, as their pages show those names already. Without it
a monteur was told the merk of his own machine was hidden. The pages and
history of those kinds stay behind `viewAny`.

Names follow the record, as on its screen: a record this person sees shows
the name of the one record each of its keys points at (a monteur's werkbon its
klant), in find-tool rows, groups per record, name columns and spreadsheets
(`Conditions::namesFor` with `pointed_at`, `onlyOnes` in a group path). The
kind itself stays as closed as before: a list of klanten, a klant by id, its
other fields, and any value the model typed in itself. A kind the person may
not read at all (projecten for a planner) is not named either.

`group` on a kind instead of a path ("klant" for foto's) goes along every road
to it at once (`Paths::every`, up to three steps): a foto counts once per
klant, and with every klant it reaches through its werkbon, machine, project,
offerte, storing or the werkbon of its afspraak. One road was taken and the
others named, and the top klant was missing the photos of its afspraken.
Where no road runs through connecting kinds, the one-record steps upward
count (machines per merk through product). Where the shortest roads include
one that gives a single record at every step, that is the answer: a
werkbon's klant is its own, not also the klanten of its afspraken. A field of
such a kind goes the same way: "klant.city" on urenregistraties is per plaats
of the klant. A unique field at the end of a path (a merk's name) groups per
record instead of being refused as a list.

Whoever sees some records of a kind and not others (`RecordKinds::
partlyVisibleTo`, a monteur's own werkbonnen, machines and afspraken) is told
so in the per-turn context: "mijn" needs no filter there, and a count is
theirs, not the company's. A zero on such a kind says it is within that part,
a read by id that finds nothing says "niet gevonden of niet zichtbaar", and a
group where most records reach nothing visible says so (`zonder_groep`).

`columns` on `read_records` adds fields to each record it names (up to ten,
or as many as `limit` asks, in the order of `sort` when given), through
`Columns` like a spreadsheet, so "wat staat er in de opmerkingen van bon 19"
is one read and not one per opmerking. A column that points at a record
whose name the person may not see is refused, in a spreadsheet as well: it
showed "6, 13, 17" under Merk. A relation that gives one record is a column
of its own (`asset` is the machine as it is named everywhere), and a field
may sit up to three such relations away (`asset.product.brand.name`). The
rows the find tools return leave out keys to kinds the person may not read,
and carry a kind's states (`verloop`) beside the status, not in `velden`.

A name that is no field or relation of the kind is answered with where it
does lead (`Paths::toward`): "productType" on a storing is "via
asset.product.productType", "customer" on a storing "via asset.customer of via
serviceOrder.customer", "customer_id" on a klant its own id. The roads of
`Paths::between` first, and otherwise roads of only to-one steps through any
kind. Every guess used to cost a round.

Opmerkingen, foto's and documenten lead back to the records they hang off
(`HangsOffARecord::hangsOff`, one relation per kind in `ATTACHABLE_TO`), and
every record with remarks has `allRemarks` beside `remarks` and
`internalRemarks`: a road takes one relation per kind, and with only the two
narrowed ones it took the internal half.

A field may be named by its label as well as its column: "Plaats" is `city`,
and "naam", "titel", "nummer" or "onderwerp" is the kind's name column
(`Fields::columnFor`), in conditions, behind one relation and in `group`.

A 0 for "machines van merk Mitsubishi" is a right answer to a wrong question; the
model passed it on as "er zijn er geen". It cannot tell a real nothing from a
mistake unless it is told, and the prompt tells it to read `let_op` before it
answers.

## Seeing what the screens show

`open_page` (`OpenPageTool`) opens a page as the person asking and returns what
their screen gets: `PageReader` sends a GET to the page's own route through
`RouteRunner::open`, as an Inertia visit (`X-Inertia`, the current asset
version), as the person, through the same middleware, form request, policy and
controller. So a chapter a page gives only some people (a product's
installation materials only to whoever may change products) is only in their
answer, and a chapter added to a page is readable the day it is added,
without a kind, a noun or a tool. The kinds above are for counting, searching and filtering
across records; a page is for what one screen shows.

- Only routes an action may also go through (`Action::reachable`: the signed-in
  app's, not the assistant's own, not `#[NotForTheAssistant]`), and only an
  Inertia page comes back: a download, a JSON route or a redirect out of the
  app is refused. Redirects within the app are followed, three at most. An
  address with another host is refused, not read as a path.
- A page that sends the person back with an error (a `Refusal`, a query its
  form request does not accept) is answered with that error, as the screen
  shows it, and not with the page the redirect leads to, which is the one
  they came from.
- It runs as a rehearsal: rolled back, mail, queues and outgoing calls faked,
  disks noted, session and cookies put back. Opening a page changes nothing.
- What Inertia shares with every page (`Inertia::getShared()`: who is logged
  in, the menu's counters) is left out, except `moduleBlocks`, which is the
  page's content.
- Long texts are cut at 1500 characters and files named, not sent
  (`Fields::withoutFileData`). While the page is over 60000 characters of
  JSON, the largest list is halved, never below ten items; that is nearly
  always a catalogue sent for a picker (every material), so the record's own
  lists stay whole. A cut list ends with "… en nog N", and `let_op` says so.

`PageContext` gives the address of the page the person is on, put together
from the matched parts, so "deze" is one `open_page` away.

## Doing what the screens do

`perform_action` runs any action a person can take on a screen: every route of
the signed-in app that changes something and whose controller takes a form
request (`App\Domain\Assistant\Actions\Action`, read from the routes, never a
list). The model names the action (`serviceorders.update`), the route's
parameters and the fields; the record numbers are bound by the router itself,
and the request that runs has to match the named route (a value with a slash, an
unknown parameter or a field starting with `_` is refused). Fields no chat can
give, a signature, consent, a password or a key, are refused by name. A field that
takes a file gets one the person sent along in the conversation (`files`: field
=> file name, from `ConversationFiles`), sent as the screen's upload would be; the
seal covers the file's contents.

`RouteRunner` sends the request through the HTTP kernel as the person (a fresh
copy of them on the guard, their session cookie, its CSRF token, `Accept:
application/json`) and reads what the screen would: a 422 with the form's
messages, a 403, or what the route flashed (`errors`, `error`, `warning`,
`success`, `info`). Before the button it is rehearsed: inside `RolledBack` (also
the eval sandbox's), with mail, queued work and outgoing HTTP faked, every local
disk replaced by a `RehearsalDisk` that notes writes and deletes, and the session
and queued cookies put back afterwards. The button shows the timeline's own
sentences for what changed (or, where the timeline records nothing, the fields
sent), the mail sent, the jobs that follow, the files touched, whether another
service would be called, and whether the screen's e-mails follow after the
commit (those listeners only run after a real commit and are not run in a
rehearsal). A rehearsal that only failed on the made-up answer of another
service may still be confirmed; the button says the outcome is not known
beforehand. The click runs it once, for real, keeping what the route did to the
session as a click would, sealed on the `updated_at` of every record the route
binds and on what the button said would follow. A rehearsed insert uses up an
auto-increment number. A controller method marked `#[NotForTheAssistant]` (a
device signing up for notifications, a sign-in coming back from Google) is no
action at all.

## What the assistant is told up front

`Catalogue::text()` explains each kind people ask about the way a new planner
would have it explained, in a block per kind with a `#[Concept]` on its model:

- what it is, and how you recognise one: the two sentences written by hand, on
  the model. Each has to belong in the manual for a new planner, true whether or
  not there is an assistant: no tool names, no instructions, no fix for one
  question somebody asked;
- its states, its fields (all the timeline names but long texts, with the
  values of an enum) and its measures, from the code;
- what it belongs to and what it has, with the relation's name, the plainest
  relation per kind only (`Paths::plain`).

The other kinds are one line of names. It is the same for everybody and sits in
the cached prefix. It is not everything: `read_records` with `describe: true`
gives every field, state, measure and relation of a kind for this person.
`Catalogue::forCompany()` adds the company's werkbon phases and what each means
to the per-question context. What differs per company or per day (counts,
brands, names) never goes in the prompt: the tools find it when it is asked.

A rule that seems to belong in the prompt usually belongs a layer down: a word
for a state is a `State`, a road between kinds is `Paths`, a guessed value is
`resolve()`, an odd result is `Diagnosis`. The prompt keeps the principles: the
answer has the shape of the question, look instead of guessing, distrust an odd
result, decide where it can and ask where it matters, deliver what was asked,
and only the outcome.

## Search results carry everything

Every search tool shapes its rows, then `RecordReader::alongside()` adds `velden`:
each readable column with a value that the row does not already have, a foreign
key with its name under the relation's name, long texts cut at 300 characters.
A field a search left out read to the model as a field the system does not keep.

## Conditions

A fixed shape, never method names:

```json
[{"field": "order_date", "op": "<", "value": "2026-10-25"},
 {"has": "events", "not": true},
 {"field": "customer.city", "op": "=", "value": "Tiel"},
 {"or": [{"field": "serial_number", "op": "empty"},
         {"field": "serial_number", "op": "like", "value": "onbekend"}]},
 {"field": "serial_number", "op": "like", "value": "volgt", "not": true}]
```

- Every condition in the list holds. `or` takes 2 to 10 conditions of which one
  must hold; an entry that is itself a list holds when all of it does
  (`{"or": [[a, b], c]}`). A measure cannot go inside `or`.
- `not: true` turns a field condition or an `or` around (on `has` it is "has
  none", as before; on `count` it is refused, turn the operator around). It is
  an exact complement: every comparison but `!=` first requires the column to be
  filled, so none comes out NULL, and a condition and the same one with `not`
  together hold every record exactly once. Without that, a machine without a
  serial was in neither "bevat onbekend" nor "bevat niet onbekend". Two
  worksheets that must cover everything are the same conditions with and
  without `not`.

- `field` is a column of the model, or `relation.column` one level deep. A
  field further away (`product.brand.name`, `asset.product.brand.name`) is read
  as the `has` it means, `{"has": "product", "where": [{"field": "brand.name",
  ...}]}`, its `not` on the `has`: the same exact complement, without the round
  a refusal cost every time the model wanted a machine's brand.
- Before anything is applied, `Conditions::resolve()` reads the conditions as
  they are meant, and what it read differently comes back under `gelezen_als`
  (the result is what is stored for an overview link, so the page shows what was
  counted):
  - `=`, `!=` and `in` on a short text column (varchar, enum) with a value no
    visible record has, but that one record's value contains or sounds like
    (`SOUNDEX`), is read as that value: "Mitsubishi" as "Mitsubishi Electric",
    "Daiken" as "Daikin". Several such values are a refusal that names them; none
    leaves the value as written, and `let_op` says what the field does hold.
  - `has` or `count` naming a kind instead of a relation (`{"has":"werkbon"}` on a
    machine) follows `Paths::between()`: the shortest roads, at most three steps,
    through `RecordKinds::CONNECTING` kinds only; a road that reaches one of the
    `HOLDERS` (a klant, a contract) only goes on to one record from there, and of
    two relations to the same kind over the same key the one with the fewest
    conditions counts (`tickets`, not `openTickets`). Every road found is an
    entry of an `or`, so a machine reaches its werkbonnen through its storingen,
    keuringen and the taak that placed it. `count` takes a kind only where that
    is one relation of one step. `group` takes a kind too, along its first road.
  - Keys are trimmed and lowercased (`" not"` cost a round), and a `group` path
    written from another kind (`serviceOrders.customer` while counting
    werkbonnen) is read from here (`customer`).
- `placeholder` holds for text that was filled in to get on with the job: empty,
  or containing one of `Placeholder::MARKERS` (onbekend, nnb, tbd, ...), the
  words `find_placeholder_records` searches with. With `not` it is "really
  filled in", the exact complement. The model used to guess the spellings
  itself, ten at a time, and ran out of steps before making the file.
  Columns are checked against the table; a hidden or permission-gated column is
  refused for a person who may not read it.
- `op` is one of `= != < > <= >= in like empty filled placeholder`.
- A state (below) takes `=`, `!=` and `in` with one of its values or their
  other words (`{"field":"status","value":"lopend"}` on a contract), also as
  `relation.state`; anything else is refused with what it can be.
- `has` names a relation method of the model; `not: true` makes it "has none",
  and its own `where` narrows the related records first (`{"has":"customer",
  "where":[{"has":"maintenanceContracts","not":true}]}`: a werkbon of a customer
  without a contract). `has` and `count` reach at most four relations deep.
- `count` names one too, with its own `where` on the related kind and an `op` and
  whole `value`: `{"count":"tickets","where":[{"field":"status","op":"!=","value":"Gesloten"}],"op":">","value":3}`.
  The related records are counted through their own visibility.
- A relation method may build its relation first and narrow it before returning
  it (`$relation = $this->hasManyThrough(...)`, a customer's `openTickets`).
- Dates are `JJJJ-MM-DD`, read on the local clock.
- `like` means "contains" (`%value%`, wildcards escaped). A `%` or `*` the model
  puts around the value is dropped first: it was searched for as a letter and
  counted nothing where 142 machines matched. `!=` also matches an
  empty column, `empty` is null (or `''` for text).
- A relation is a public method of the model returning one of Eloquent's
  relation builders (checked in its source or return type before it is ever
  called), not `morphTo`, to a kind this person may read; that kind's own
  visibility is applied inside the `whereHas`.
- `group` may also follow up to three relations: `executingUsers` (per monteur),
  `serviceOrders.customer` (hours per customer through the werkbon), `asset.product.productType` (storingen per productsoort),
  `customer.city`. A record counts once in every group it reaches, records
  reaching none this person may see are "(geen, of niet zichtbaar)", each step is read through its kind's visibility,
  and it is worked out per record over at most 2000, named as the timeline
  names the record (`historyLabel`).
- `group` takes one of the model's own columns (not a moment, and not a unique
  one: that is a list, and a list is a link), largest 50 groups; a foreign key
  comes back with the name through `$activity_relations`, only for related
  records this person may see and only when they may read the name's column.
- A text column is compared as text, also when the value is a number: MySQL
  would otherwise compare both as numbers, and `'Tiel' = 0` is true there.
- A yes/no is `true`/`false`, `1`/`0` or `ja`/`nee`, for a field and for `not`
  alike.
- A scope used inside a `whereHas` qualifies its columns (`whereKey`,
  `qualifyColumn`): the relation may join a pivot with an `id` of its own.

`App\Domain\Assistant\Reading\Conditions` turns them into a query on
`Model::visibleTo($user)` (or the plain query when `viewAny` is the whole rule).
The count, the sum and the grouping run that query; the overview page applies
the same conditions on top of its own query, which follows the same policy and
scope. With `?filter=` an overview drops the defaults that would narrow it
further (the projects list shows every status, the quotes list too; a status
chosen on top of that is sent along on every visit, `defaultStatusWith`), and the
pages that bring back filters remembered in the browser (werkbonnen,
storingen, producten, machines) skip that (`resources/js/Utilities/assistantFilter.js`).
A search or a change of filter on the page keeps `filter` in the URL and narrows
further; the bar then says so.

## One-time filters on overview pages

`assistant_filters` (tenant table): `uuid`, `user_id`, `kind` (the model's
class name, like every `_type` column here), `conditions` (json), `summary` (the
Dutch sentence shown above the list), timestamps. The summary is made from the
conditions by `Conditions::describe`, never written by the model, so the bar
cannot claim something the filter does not do.

A link is `/<overview>?filter=<uuid>`. The overview controller applies its own
rules as always, then `AssistantFilter::applyTo($query, $request)` narrows it
further. A filter can only narrow what the page already shows. The person who
opens the link sees their own share of the records, whoever made the filter. The
conditions are compiled again with the opener's permissions; a condition they
may not use empties the list, and the bar says why.
The main layout shows the summary with one click to drop the filter. The
summary is described again for whoever opens the link, so it names only records
they may see; when a condition is closed to them the bar says only that they
cannot use this filter, because the summary would name the field and the value.
A condition that no longer fits the records (a field dropped or renamed since)
empties the list with "Dit filter klopt niet meer — vraag het de assistent
opnieuw": only a refusal of a field behind a permission or a relation to a kind
closed to the opener (`ClosedToThisPerson`) is put down to their rights.
A link to a filter that no longer exists, or to one for another list, shows
nothing (not everything) with "Dit filter bestaat niet meer — vraag het de
assistent opnieuw". Filters are kept as long as the assistant's conversations
(`assistant.keep_months`, six when that is empty or not a whole number) and
removed nightly, one job per tenant (`PruneAssistantFiltersJob`), and by
`assistant:prune`, with the same `--months` as the conversations. The overviews that
take a filter are the `SCREENS` entries with `filter`; each calls
`$query->tap(AssistantFilter::from($request))` in its index action and keeps the
query string on its paginator. The users overview shows no deleted users with a
filter, since the count covers the active ones.

The filter is compiled once per request: `applyTo` records whether it applied or
was refused, and the bar reads that instead of compiling it again.
