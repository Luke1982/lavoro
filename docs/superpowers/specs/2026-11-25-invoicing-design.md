# Invoicing module ("Facturen") — design

Status: **draft, waiting on decision D1** (who owns the legal invoice number). Everything below assumes the recommended answer (approach A) unless marked otherwise.

## 1. Intent

A Lavoro customer (an installer, maintenance firm or technical service company) should be able to bill its own customers from Lavoro:

- for work orders: materials, hours and call-out fees,
- for maintenance contracts, billed in advance per period,
- for projects, in instalments,
- for accepted quotes.

Each invoice must be legally correct in the Netherlands, must never bill the same work twice, and must be bookable into the bookkeeping package the customer already uses.

The module is already in the catalogue: `invoices` ("Facturen", €27.50, plus the "Offertes + Facturen" bundle in `2026_08_27_000001_create_licensing_catalogue_tables.php:62-67`). The tenant-licensing spec says the feature itself doesn't exist yet. This design fills that gap.

### Goals
- Go from billable work to a draft invoice to an issued invoice in a few clicks, and in bulk.
- Tax-office-proof: a continuous number series, every field art. 35a Wet OB requires, VAT shown per rate, reverse charge, and credit notes instead of edits.
- An issued invoice is frozen: data snapshot, archived PDF and UBL file, never re-rendered from live data.
- A reliable "not yet invoiced" view, computed from the sources, plus a warning for work that passes the legal deadline (the 15th of the next month).
- Fits the bookkeeping connectors that already exist: issued invoices are booked there under Lavoro's number.
- The line and VAT model follows EN 16931 from day one, so Peppol and the Dutch B2B e-invoicing mandate (1 July 2030) only add a transport.

### Non-goals (this version)
- Full bookkeeping: no general ledger, balance sheet or VAT return. The customer's bookkeeping package keeps doing that.
- Foreign currencies (EUR only), self-billing, the cash-basis VAT scheme (kasstelsel), margin schemes.
- Bank reconciliation inside Lavoro. Payment status comes from the bookkeeping package or is registered by hand.

### Anti-goals: failure even if it "works"
- An issued invoice whose content can still change: through an edit, a re-render with today's address or IBAN, or today's material price.
- Two invoices for the same hours or material: one from Lavoro and one through the existing "send work order" path, or two Lavoro invoices.
- A number that is reused or quietly skipped.
- Invoices that cannot be read or exported once the customer leaves Lavoro.

## 2. What exists today (findings)

**Landlord side** (MajorLabel billing its customers, central database). This is the template, but it cannot be reused as code: it is hard-wired to the central connection, the `Tenant` model as buyer and subscription logic.

| Piece | Reuse as |
|---|---|
| `InvoiceNumbers`: counter row + `lockForUpdate` + `max(counter, highest)` inside the issuing transaction | **Pattern.** Port it into a generic numbering service on the default connection. |
| `Invoice::hasLeftTheBuilding()`, delete only the newest, credit note via `credits_invoice_id` + unique index | **Pattern.** No longer needed for deletion, because drafts carry no number (§5). |
| `Money` (integer cents, `human`/`machine`) | **Direct reuse.** |
| `InvoiceBooker::booking()`: spreads the VAT remainder over the lines so they add up to the cent | **Pattern** for connectors that want VAT per line. |
| `InvoiceUbl` (NLCIUS, written by hand) | **Replace.** It is not validated and will fail BR-27 (negative price), BR-CO-11, Peppol R003/R010/R020, and it only knows category S. |
| `InvoiceDocuments` (dompdf), `InvoiceMailer` | **Pattern.** The tenant side has its own transport (`TenantMailTransport`, `ApplyTenantSender`, `CopyMailToSentFolder`). |
| `SepaDirectDebit` (pain.008.001.02) | Later (phase 4). It has no mandate entity and decides first-collection (FRST) per tenant instead of per mandate. |

**Tenant side:**

- **Quotes are the most invoice-like model.**
  - `QuoteTotals` computes in cents and works out VAT per rate over the sum of its lines, which is the right rule.
  - `VatRates` is the only list of rates (21/9/0).
  - `QuoteLineDrafts` copies catalogue prices at the moment a line is added (a snapshot).
  - `QuoteOrigins` turns a work order into priced lines, with hours becoming "Arbeid" at `quote_hourly_rate`.
  - `PaymentSchedule` holds instalments in percent.
  - `QuoteVersion.snapshot` freezes what was sent.
  - On screen, `QuoteLineRow`/`QuoteAddBar`/`QuoteDocument` and `QuotePdf` are the line editor and document to reuse.
- **Work orders:**
  - `materiables` stores **no price**, so every screen, PDF, `ProjectFigures` and `ServiceOrderSender` reads today's `material.price`.
  - Freeform lines have no price at all.
  - Hours exist (`EventUserExecution::hoursWorked`), but no rate is stored anywhere.
  - Call-out fees and mileage are not modelled.
  - The "invoiced" state is a stage flag (`is_invoiced_state`) plus a free-text `external_invoice_no`, set through `ServiceOrderInvoiceRecorded` → `AdvanceOrderToInvoicedStage`.
  - The materials lock after sending exists only in the frontend.
- **Today's bookkeeping path:**
  - `ServiceOrderSender` sends **only catalogue materials, at a fixed 21%**, as a sales order, draft invoice or final invoice, and the bookkeeping package assigns the number.
  - `SalesDocumentData` / `ReceivesSalesDocuments` are generic enough to reuse.
- **VAT and customers:**
  - There is no VAT master data: no rate per material or product, no reverse-charge flag, no consumer flag on a customer (only on `Quote`), no payment term per customer.
  - The customer does have `billing_customer_id`, `invoice_email`, a postal address, `vat_number` and KvK number.
- **Contracts:** price per interval, a formula version that can recalculate silently, no "invoiced until" and no VAT.
- **Milestones** have no amount.
- **Numbering:** `YearlyCounter` (quotes, projects) is atomic but has no check against the numbers actually in use. One numbering service should serve all of them in time.
- **Money storage:** in the database it is decimal euros, in PHP floats. VAT is computed in JS with `0.21` (`ShowPage.vue:1313`, `MaterialsFinancialOverview.vue:163`), and those two boxes don't even use the same set of lines.

**Unrelated, found along the way:** `Landlord/InvoiceController::invoices()` passes the whole `Tenant` model as a page prop. `Tenant` has no `$hidden`, so `tenancy_db_username` and the decrypted `tenancy_db_password` (60 characters, confirmed with `toArray()`) reach the browser of anyone with panel access. This needs its own fix: `$hidden` on `Tenant`, or select only the fields the page needs.

## 3. The rules this module enforces (Dutch and EU)

Sourced in the research notes. Rules marked ⚠ have no primary text and rest on practice.

1. **Required content (art. 35a Wet OB):**
   - Seller: name, address, VAT number, KvK number.
   - Buyer: name and address, plus the buyer's VAT number for reverse charge or intra-EU.
   - Invoice date and a unique consecutive number.
   - What was supplied: nature and quantity.
   - Delivery date, or the period for ongoing services.
   - Net amount per rate and unit price, VAT rate, VAT amount.
   - Discounts that are not already in the unit price.

   Finalising is refused (`Refusal`) while any of these is missing, and each refusal names the field.
2. **Deadline:** issue no later than the 15th of the month after delivery. From 2030, ViDA requires 10 days for intra-EU B2B, so the deadline is a setting with 15th-of-the-month as the default.
3. **Numbering:** consecutive "in one or more series", never reused. Several series are allowed (by type or by year). ⚠ Gaps must be explainable, so gaps are made impossible by design: a number is only assigned inside the transaction that issues the invoice.
4. **No edits after issuing.** Corrections go through a credit note that refers to the original. A partial credit is allowed. The credit counts in the period of its own invoice date. Credits per VAT rate never exceed the original.
5. **VAT:**
   - Rates 21 / 9 / 0, plus exempt, domestic reverse charge (*btw verlegd*, subcontracting in construction), intra-EU reverse charge (with a VIES check), export, and KOR (the small-business scheme).
   - Reverse charge requires the text "btw verlegd", the buyer's VAT number and no VAT amount. It is narrow (KG:210:2025:11): it covers physical work on property in construction or metal construction, not maintenance of movable machines. So it is never switched on silently.
   - Work on property abroad is taxed in that country. Flag it, don't solve it.
   - Rounding: VAT per category = the sum of line net amounts × rate, rounded once. That satisfies both the tax office ("per line or on the total, consistently") and Peppol BR-CO-17.
6. **Advance and instalment invoices** are real invoices with VAT. The final invoice deducts them per VAT rate and refers to them. A contract billed in advance owes VAT on the invoice date. Early termination is credited pro rata.
7. **Wet ketenaansprakelijkheid** (chain liability): an invoice to a main contractor also carries the contract reference, the period, the work, and the G-account split.
8. **Payment terms:** B2B default 30 days, maximum 60, maximum 30 when a large company pays an SME. Statutory commercial interest is 10.4% (versioned). Debt collection under the WIK: consumers get a free 14-day letter first.
9. **Retention:** 7 years, 10 for anything on property, in the form it was sent. Store the PDF and XML as sent, with a hash, and keep the link to the work order and hours (the audit trail).
10. **E-invoicing:**
    - B2G already requires Peppol or NLCIUS.
    - Belgium has had B2B Peppol since 1 January 2026; it doesn't bind NL suppliers, but Belgian buyers expect it.
    - Dutch domestic B2B is mandatory from 1 July 2030 (the bill is in consultation until 16 December 2026).
    - So now: EN 16931 data, and a UBL Invoice/CreditNote that passes schematron validation. Later: a Peppol access point as an integration.

## 4. Approaches — decision D1: who owns the legal invoice?

**A. Lavoro is the invoicing system (recommended).** Lavoro numbers, renders, archives and sends the invoice, and books it in the bookkeeping package as an *already-issued sales invoice under Lavoro's number*. Most packages offer this: e-Boekhouden `AddMutatie FactuurVerstuurd`, Moneybird external sales invoices, Exact sales entries, SnelStart sales bookings, AFAS financial entries, Business Central with an external document number. ⚠ This must be verified per connector. Payment status comes back from the package.
- *For:* this is what the module sells. It works without any package, everything stays under our control (VAT categories, reverse charge, G-account, instalments, contracts, Peppol in 2030), and there is one numbering authority.
- *Against:* the largest build, plus a new connector capability for six packages.

**B. Lavoro proposes, the package invoices.** Extend today's "send work order": priced lines, hours, VAT per line, contracts and instalments become draft invoices in the package, which numbers and sends them.
- *For:* cheap, and the tax responsibility stays in the package.
- *Against:* hardly a module. Every rule (reverse charge, instalment deductions, G-account) has to be translated six times into what each package supports, and customers without a package get nothing.

**C. A setting per tenant:** A or B. Doubles the paths that must never invoice twice. Only worth it if an important group of customers insists on B. Rejected for now.

**Either way:** a tenant with the module has one path. Today's "Send to …" button for work orders stays for tenants *without* the module, and disappears for work orders once the module is active. A work order that already went that way (`sent_to_administration` or `external_invoice_no`) never enters the "not yet invoiced" list. That is the double-invoicing guard between the two worlds.

## 5. Design (assuming A)

### 5.1 Money and units
- New tables store **integer cents** (`*_cents`, signed).
- Quantities are `decimal(12,3)`. Unit prices are cents, ⚠ or `decimal(14,4)` if fractional prices (kWh, per-metre) turn out to matter, which is the builder's call.
- Line net = `round(quantity × unit_price × (1 − discount%))` in cents.
- Decimal euros from materials, products, quotes and contracts are converted once, at the moment a draft line is made, through `Money`.
- The JS 21% calculations on the work order are replaced by totals computed on the server through the same calculator (`InvoiceTotals`, the cents rule of `QuoteTotals` generalised). The quote keeps its own until it is migrated.

### 5.2 VAT master data
- **`vat_codes` table:** `code`, `label`, `rate` (decimal 5,2), `category` (EN 5305: `S`, `Z`, `E`, `AE`, `K`, `G`, `O`), `invoice_text` (for example "Btw verlegd", "Vrijgesteld van btw", "KOR"), `valid_from`, `valid_until`, `is_default`.
  - Seeded: 21 S (default), 9 S, 0 Z, verlegd AE, intra-EU K/AE, export G, exempt E.
  - Rate changes become a new row with a date, never an edit.
- `materials.vat_code_id` and `products.vat_code_id`, nullable, meaning "the default".
- **On the customer:**
  - `vat_regime`: `domestic` | `reverse_charge` | `intra_eu` | `outside_eu` | `consumer`, default `domestic`.
  - `payment_term_days` (null means the tenant default).
  - `invoice_language` (`nl`/`en`).
  - `vies_checked_at` and `vies_result`.
  - `peppol_id` (later).
  - `einvoice_consent`.
- **On a project:** `vat_regime` override (reverse charge is often per project) and G-account fields (phase 3).
- **How a line gets its VAT** (`VatResolver`, one place):
  1. The invoice regime: anything but domestic/consumer forces AE/K/G on every line.
  2. Otherwise the line's own code.
  3. Otherwise the material/product code.
  4. Otherwise the default.

  The regime is copied onto the invoice and can still be changed on the draft.
- **Connector mapping:** each package has its own VAT codes. Map them per connection through `integrationables` on `vat_codes` (the same rule as everything else). Finalising refuses when a code is used that the booking connection has no mapping for, rather than booking it wrongly.

### 5.3 Data model (tenant database, `database/migrations/tenant/`)

**`invoice_series`**
- `name`, `kind` (`invoice` | `credit_note`), `pattern` (for example `{year}-{counter:5}`, prefix allowed), `resets` (`never` | `yearly`), `is_default`.
- A credit note uses its own series or shares the invoice series (a setting).

**`invoice_counters`**
- `series_id`, `period` (for example `2026`, or `all`), `last_number`.
- Unique on (`series_id`, `period`).

**`invoices`**
- **Identity and lifecycle**
  - `series_id`, `number` (null until issued; unique on (`series_id`, `number`)), `kind` (`invoice` | `credit_note`).
  - `status`: `draft` → `issued`. That is all. "Credited" is derived from credit notes, not a state.
  - `payment_status`: `open` | `partial` | `paid` | `uncollectible`. "Overdue" is computed from `due_on` and never stored.
- **Who**
  - `customer_id`: the invoice customer after `billing_customer_id` is resolved.
  - `ordered_by_customer_id`: the original customer, if different.
  - `contact_id`.
- **Snapshot, written when issued**
  - `seller` (JSON from `Company::details()` plus the bank account holder's name, for the Verification of Payee check).
  - `buyer` (JSON: name, address, VAT number, KvK, email).
- **Dates**
  - `invoice_date`, `supply_date` | `period_start` / `period_end`, `due_on`, `payment_term_days`.
- **References**
  - `buyer_reference` (purchase order number; required for Peppol R003, taken from `external_purchaseorder_no`).
  - `project_id`, `maintenance_contract_id` (for the G-account / chain-liability fields and filtering).
- **VAT, totals, credit link**
  - `vat_regime`.
  - `net_cents`, `vat_cents`, `gross_cents`, `paid_cents`.
  - `credits_invoice_id` (self foreign key; only on a credit note; not unique, so several partial credits are allowed).
- **Issuing and sending**
  - `issued_at`, `issued_by`, `content_hash`.
  - `sent_at`, `sent_via`, `send_error`.
- **Text**
  - `intro_text`, `footer_text`, `internal_note`.

**`invoice_lines`**
- `invoice_id`, `position`, `kind` (`item` | `text` | `heading`).
- `description`, `quantity`, `unit` (UN/ECE code plus a label), `unit_price_cents`, `discount_percent`, `net_cents`.
- `vat_code_id` + a snapshot of `vat_rate` and `vat_category`.
- `ledger_account_id`, `period_start` / `period_end`.
- `billable_type` / `billable_id` (morph to the source).
- `credits_line_id` (on credit lines).
- `deducts_invoice_id` (on a final invoice: the instalment it deducts).

**`invoice_vat_totals`** (written when issued)
- `invoice_id`, `vat_code_id`, `category`, `rate`, `base_cents`, `vat_cents`.
- This is what the PDF, UBL and booking read. Nothing recomputes it.

**`invoice_payments`**
- `invoice_id`, `amount_cents`, `paid_on`, `method`, `source` (`manual` | `<connection>`), `external_id`.
- For now one invoice per payment. An allocation pivot can come later if a bank import arrives.

**Files:** `Storage::disk('local')`, `invoices/<id>/<number>.pdf` and `.xml`, served through `/files/...` by id (multi-tenancy rule). The hash covers the snapshot JSON + PDF + XML.

**Traits:** `Invoice` uses `HasActivities` and `RecordsHistory`. `InvoiceLine` sends its history to the invoice (`historyTimelines()`).

**Immutability:** a model guard (`updating`/`deleting`) refuses every change to an issued invoice or its lines, except `payment_status`, `paid_cents`, `sent_*` and `internal_note`. Form Requests and the policy refuse first. The guard is the last line of defence.

### 5.4 Where billable lines come from: the "not yet invoiced" list

No "invoiced" flag on the sources. **A source counts as invoiced when an item line on an issued invoice points at it, and no credit line cancels it.** A draft line reserves the source as well, so two drafts cannot pick up the same material. Crediting frees it again. This rule lives once, in `Billables`.

Each source implements a small `Billable` contract: `billableLines(): array<DraftLine>`, plus `billingCustomer()`, `vatRegimeHint()` and `supplyDate()`.

| Source | Lines | Price from |
|---|---|---|
| Material on a work order or task (`materiables` row) | qty × material | `material.price` **at the moment the draft is made** (snapshot on the line) |
| Freeform material | qty × description | entered on the draft. **Finalising is refused at €0 unless explicitly marked "free of charge".** |
| Hours (`EventUserExecution`) | worked hours per appointment and per technician, optionally travel time | a **labour service** (a `Material` with `is_service`) |
| Call-out fee | 1 per appointment, or per work order (setting) | a service material, set in the invoice settings |
| Contract period | 1 × the contract price for `[period_start, period_end]` | `maintenance_contracts.price` **as it is at that moment**, snapshotted, so formula recalculation never changes an issued period |
| Project instalment | % or an amount of the agreed price | a new `project_billing_terms` table (below) |
| Accepted quote, fixed price | instalments per `PaymentSchedule`, or one line | quote totals per VAT rate |

**Hours:**
- The labour service comes from a tenant setting (`invoice_labour_material_id`), with an optional per-user override (`users.labour_material_id`) for apprentice versus senior technician rates.
- That reuses prices, VAT and ledger accounts of materials without any rate system of its own.
- Rounding of hours (for example to 15 minutes) is a setting.
- `quote_hourly_rate` becomes the default price of that service. The builder sorts out the migration.

**Contracts:**
- Billed in advance per `price_interval`.
- The next period is derived: the day after the highest `period_end` on non-credited lines for that contract, or the contract start.
- A daily job per tenant (`routes/console.php` loops over tenants and dispatches one job each) makes drafts for contracts whose next period starts within N days (setting, default 14), when the contract has `auto_invoice` on.
- Stopping a contract offers a pro-rata credit for the period already billed.

**Fixed price versus actuals:**
- A work order that came from an accepted quote with `pricing_method = vaste_prijs` gets its lines from the quote, not from its materials and hours.
- `regie` (time and materials) takes the actuals.
- The work order needs `quote_id` for that. Today only `quotes.service_order_id` exists, so the builder adds the relation.

**Project instalments (`project_billing_terms`):**
- Fields: `project_id`, `position`, `description`, `percent` | `amount_cents`, `trigger` (`date` | `milestone_id` | `manual`), `due_on`.
- Created from an accepted quote's `PaymentSchedule`, or entered by hand.
- An instalment invoice carries the full VAT.
- The final invoice adds all actuals or the contract amount, and deducts the earlier instalments as negative lines per VAT rate, referring to them (`deducts_invoice_id`).
- Invoice total < 0 is refused: then it is a credit note. *(Phase 2.)*

**Werkbon side effects:**
- When an invoice is issued, every work order it covers gets the Lavoro number in `external_invoice_no` through the existing `ServiceOrderInvoiceRecorded` signal. `AdvanceOrderToInvoicedStage` then moves the order, and nothing in the stage logic changes.
- **Server-side lock:** the material, freeform and hours Form Requests refuse changes to a source that is on an issued invoice. This also fixes the lock that today exists only in the frontend.
- A full credit does not reopen the work order. It frees the lines and says so on the timeline.

### 5.5 Building drafts ("Te factureren")

- **Screen:** Facturen → Te factureren. The not-yet-invoiced items are grouped by invoice customer, then by work order, contract or project.
  - Filters: period, customer, type, "past the deadline".
  - A badge shows items older than the legal deadline.
- **Grouping**, per customer with a tenant default (`invoice_grouping`):
  - `per_order` (default): one invoice per work order or contract period.
  - `per_project`.
  - `per_period`: a collective monthly invoice per customer.
  
  Groups are always split further by VAT regime.

  Merging happens **before** issuing: one invoice, one number, lines grouped under a heading per work order. There is never an invoice of invoices (ServiceTitan's trap).
- **Bulk:** select and "make drafts" runs in `Signals::asBatch()`, bounded by `LimitsBulkSelection`.
- **One-off:** "Factureren" on a work order, project, contract or quote opens the draft of that source. "New invoice" with free lines is also possible.
- **The draft:**
  - Fully editable: lines, prices, VAT, texts, dates.
  - "Refresh from source" pulls in lines added later.
  - Delete is free, since a draft has no number.
  - It is a page that reuses the quote's line editor (`QuoteLineRow` / `QuoteAddBar`, generalised into a shared line-editor component — reuse, not a copy).

### 5.6 Issuing (`IssueInvoiceAction`)

In one transaction:
1. Lock the invoice (`lockForUpdate`).
2. Check the required fields:
   - seller VAT and KvK numbers;
   - buyer name and address;
   - buyer VAT number when the regime is reverse charge or intra-EU;
   - at least one item line;
   - no unpriced freeform line;
   - a VAT mapping for the booking connection;
   - total ≥ 0 for an invoice, ≤ 0 for a credit note.

   Each failure is a `Refusal` with the reason.
3. Snapshot the seller and buyer.
4. Compute and store `invoice_vat_totals` and the totals.
5. Lock the counter row, number = max(counter, highest used) + 1, write the number, set `issued_at`.
6. `Signals::dispatch(new InvoiceIssued($invoice))`.

After commit (listeners with `ShouldHandleEventsAfterCommit`):
- Render the PDF and UBL from the snapshot only.
- Store them and the hash.
- Book in the bookkeeping package.
- Update the work orders.

Rendering is deterministic, so a failed render can retry. The invoice is not sendable until its files exist.

Bulk "issue the selected drafts" goes through the same action, one transaction per invoice, so one refusal does not block the rest. The result lists what was refused and why.

### 5.7 Credit notes (`CreditInvoiceAction`)
- From an issued invoice:
  - **Full:** all lines negated.
  - **Partial:** choose lines, and per line a quantity or an amount.
  - **Free amount** per VAT rate.
- It becomes a **draft** credit note. It is numbered when issued, like an invoice.
- Credits per VAT category never exceed what the original has left. That is checked when issuing, under a lock on the original.
- **"Credit and correct"** issues the full credit note in one step and opens a draft copy of the original to fix.
- Amounts are stored negative. The UBL is a `CreditNote` (type 381) with positive amounts and a `BillingReference`.

### 5.8 Sending
- Mail through the tenant transport (`TenantMailTransport`, `ApplyTenantSender`, `CopyMailToSentFolder`).
- The PDF and UBL are attached. The recipient is `invoice_email`, then `email`.
- Text comes from a template in the invoice settings.
- Failure is stored in `send_error` and the invoice stays issued (like `InvoiceMailer`).
- **Phase 3:** Peppol through an access point as a connector in `app/Domain/Integrations`, with a `SendsEInvoices` capability (status delivered or rejected), for customers with a `peppol_id`.
- Download PDF/UBL for sending by hand counts as sent (`sent_via = download`). That makes the "left the building" lesson from the landlord code explicit.

### 5.9 Bookkeeping
- **New capability `BooksSalesInvoices`** (interface in `Contracts/`):
  - `bookSalesInvoice(BookedInvoiceData): PushedDocument`
  - `bookCreditNote(...)`
- `BookedInvoiceData` = number, dates, customer link, lines with ledger account and mapped VAT code, VAT totals per code, PDF attachment where the package takes one.
- The connector only translates. Linking the customer goes through the existing `Synchronizer::ensureLinked`.
- The link from invoice to external booking is an `integrationables` row.
- **Failure:** `IntegrationUnavailable` is retried by the queue. A `Refusal` is shown on the invoice as "niet geboekt: …" with a "Book again" button. It never rolls back the issued invoice.
- **Payment status:** an optional `PullsPaymentStatus` capability, scheduled per tenant, updates `payment_status` and `paid_cents` and writes `invoice_payments` with `source = <connection>`.
- **Order of connectors:** e-Boekhouden first (the SOAP client and `forCustomer` exist), then Moneybird and Exact, then SnelStart, AFAS and Business Central.

### 5.10 Documents
- **PDF:** dompdf, A4, in the same visual family as `QuotePdf`, with the logo from `Company::pdfLogo()`.
- **Content:**
  - Everything from §3.1.
  - The VAT table per rate and category.
  - The regime text ("Btw verlegd", the intra-EU text with both VAT numbers).
  - The payment line: IBAN + the account holder name exactly + the invoice number as payment reference.
  - The period per line for contracts.
  - The heading per work order on collective invoices.
  - For credit notes, "Creditfactuur voor factuur X".
- **UBL:** generated with **`josemmo/einvoicing`** (MIT; EN 16931 UBL, Peppol preset, `validate()`) instead of hand-written XML.
  - Peppol BIS 3.0 by default, NLCIUS for government buyers.
  - Tests validate against the official schematron, not with XPath spot checks.
  - The landlord `InvoiceUbl` can later move onto the same generator.

### 5.11 Payment, reminders, interest (phase 3)
- **Payment:**
  - Register a payment by hand (partial allowed).
  - "Mark uncollectible", which keeps the VAT reclaim date: due date + 1 year.
- **Reminder schedule** per tenant, with a customer override: days after due date, text, and "with interest/collection costs".
- **B2B and B2C branch differently:**
  - Consumers always get the free 14-day letter first, with the WIK costs stated.
  - Collection costs follow the WIK scale (minimum €40).
  - Statutory interest comes from a versioned rate table: commercial 10.4% since 1 July 2026, consumer 4%.
- **What is stored:** what was sent (`invoice_reminders`: invoice, level, sent_at), not what is due.

### 5.12 Permissions, module, signals, assistant
- **Module `invoices`:**
  - Routes use `tenant.module:invoices`.
  - The policy re-checks `licensed()`.
  - The menu has `"module": "invoices"`.
  - Scheduled jobs check `hasModule('invoices')`.
  - A legitimate module: a customer who invoices from their bookkeeping package does not want it.
- **Permissions** (seeded in a migration):
  - `invoice.read`, `invoice.create` (drafts), `invoice.issue`, `invoice.credit`, `invoice.send`, `invoice.register_payment`, `invoice.manage_settings` (series, texts, defaults, VAT codes).
  - Amounts already sit behind `serviceorder.see_financials` elsewhere; invoices are financial by nature, so `invoice.read` implies amounts.
  - Form Requests call the `InvoicePolicy` (memory rule: `hasPermission` lives in policies).
- **Signals** (`app/Domain/Signals/Invoices/`):
  - `InvoiceDrafted`, `InvoiceDraftDeleted`, `InvoiceIssued`, `InvoiceSent`, `InvoiceSendFailed`, `InvoiceBooked`, `InvoiceBookingFailed`, `CreditNoteIssued`, `InvoicePaymentRegistered`, `InvoicePaid`, `InvoiceMarkedUncollectible`, `InvoiceReminderSent`.
  - Each one sets `activityContext()` (the customer, plus every work order, contract and project on the invoice) and `requiredPermission('invoice.read')`.
  - Dutch descriptions with number and amount.
- **Assistant:**
  - Read tools: `FindInvoiceTool` and `SummarizeReceivablesTool` (open, overdue, per customer).
  - `SummarizeCustomerTool` / `SearchServiceOrderTool` gain "invoiced in invoice X".
  - Write: `DraftInvoiceTool` (draft only, confirmable). Issuing stays a human click.
  - Update `docs/guide/handleiding.md` with a "Facturen" chapter in the same change.

### 5.13 Retention and leaving
- An issued invoice cannot be deleted: no route, the model guard, no cascade. `customers` → `invoices` is `restrictOnDelete`, and a customer with invoices is archived, not deleted.
- **Tenant deletion:** the provisioner refuses to delete a tenant with issued invoices from the last 10 years unless an export (ZIP of PDF + UBL + CSV ledger) has been made and downloaded, and that is logged.
- A `tenancy:doctor` check is ⚠ to be decided by the builder (memory rule: operational preconditions go into the doctor).

## 6. Phasing

1. **Core:**
   - VAT codes and regimes.
   - Number series.
   - Invoices, lines and VAT totals.
   - Drafts from work orders (materials, freeform, hours, call-out fee) and free invoices.
   - Issuing with the snapshot, PDF and validated UBL.
   - Mail.
   - Full and partial credit notes.
   - Manual payment.
   - Work-order lock and stage.
   - Booking to e-Boekhouden and Moneybird.
   - Permissions, signals, manual chapter, assistant read tool.
2. **Recurring and projects:**
   - Contract billing in advance, with automatic drafts.
   - Project instalments from `PaymentSchedule`, and final invoice deductions.
   - Fixed-price quotes.
   - Collective invoices per period.
   - Exact, SnelStart, AFAS and Business Central booking.
3. **Collecting:**
   - Payment status from the bookkeeping package.
   - Reminders and interest.
   - VIES check.
   - Peppol access point.
   - G-account / chain-liability fields.
4. **Later:** SEPA direct debit with a mandate entity (port of `SepaDirectDebit` to pain.008.001.08), the ICP export, the migration of quotes to the shared numbering service and cents.

## 7. Calls made in this document (please check)
- Integer cents for the new tables; conversion from decimals at the draft line.
- Drafts carry no number, which removes the "delete only the newest invoice + give the number back" machinery entirely.
- `status` has two values; payment status is separate; "overdue" is computed.
- "Invoiced" is derived from invoice lines with a morph to the source. There is no flag on the sources.
- Hours are priced through a labour service material, not a new rate system.
- VAT rounding is per category over the line totals, fixed, not a setting.
- Merging happens before issuing, split by VAT regime.
- `josemmo/einvoicing` for UBL.
- The existing "Send to …" button disappears for work orders of tenants with the module.

## 8. Open for the builder
- Per connector: the exact endpoint for "book an already-issued invoice under our number" (§5.9 ⚠), and whether the PDF can be attached.
- Unit price precision (cents versus 4 decimals).
- Hour rounding defaults; whether travel time is billed as hours or as a call-out fee.
- How `quote_hourly_rate` becomes the labour service.
- How the regime is shown and chosen in the customer form (`vat_number` sits behind `customer.see_sensitive`, but the regime does not need to).
