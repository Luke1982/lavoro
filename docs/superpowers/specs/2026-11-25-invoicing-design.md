# Invoicing module ("Facturen") — design

**Revision 2, 2026-12-21.** Revision 1 (2026-11-25) was checked again against four sources: the code as it is now (150 commits later), the manual, the APIs of the six bookkeeping packages, and the accounting rules. It was also extended for invoicing on behalf of several companies. §0 lists what changed.

**Status:** D1 is decided: Lavoro issues the invoice (approach A, §2). The questions in §22 are still open; after them comes the implementation plan.

## 0. What changed in revision 2

- **Several companies.**
  - Each invoice is issued by one company (legal entity) of the customer.
  - That company has its own number series, legal details, letterhead values, sender address and bookkeeping administration.
  - Bookkeeping connections become per company (§4, §15.6).
- **An invoice no longer closes a werkbon.**
  - Revision 1 wrote the invoice number into `external_invoice_no`. That moves the werkbon to the invoiced stage, skips the closing requirements and locks the mechanics out, on every partial invoice.
  - Now the invoiced stage means "closed and nothing left to invoice" (§9).
- **Sources corrected** (§8):
  - Werkbon lines carry a unit and are priced per unit.
  - *Vaste prijs* werkbonnen bill the quote, not their planned materials.
  - *Nacalculatie* keeps the agreed quote prices.
  - Hours and call-out fees are settings, because many customers book them as *Dienst* lines today and would otherwise be billed twice.
  - Products delivered by tasks, contract one-off costs, stelposten and what a contract covers are now handled.
- **Bookkeeping checked per package** (§15).
  - All six can carry Lavoro's number, each with its own limits:
    - Exact: digits only.
    - AFAS: 12 characters, unique across all administrations.
    - Business Central: keeps its own posted number next to ours.
  - Three packages take our VAT amounts as sent; three recompute them, so we must check the result.
- **Locks cover every path that changes or deletes something already invoiced.** That includes hours, which have no lock at all today, and saves made offline (§9).
- **Code rules added since revision 1, now followed:**
  - a letterhead kind *Factuur*;
  - module blocks, extended to werkbon, project, contract and company pages;
  - the assistant's read layer instead of bespoke tools;
  - `seat_permission_rules`;
  - sortable lists and bulk actions (§13, §17).
- **Rules updated** (§3):
  - statutory interest from 1 January 2027;
  - the draft Dutch e-invoicing bill (consultation closed 16 December 2026);
  - art. 2:186 BW: statutory name and seat on invoices;
  - a decision rule for reverse charge;
  - credit notes always as type 381;
  - retention.
- **Dropped:**
  - the bespoke assistant tools;
  - `service_orders.quote_id`: the link already exists as `quotes.service_order_id`;
  - deduction lines for quote instalments;
  - "archive the customer": no archive exists.

## 1. Intent

The customer is an installer, maintenance firm or technical service company, sometimes running several BVs. It bills its own customers from Lavoro:
- werkbonnen: materials, hours and call-out fees;
- maintenance contracts, in advance per period;
- projects and accepted quotes, in instalments.

Every invoice must be:
- legally correct in the Netherlands;
- issued by the right company;
- never billed twice;
- booked in the bookkeeping package under the same number and the same amounts.

The module is already in the catalogue: `invoices` ("Facturen") and the bundle "Offertes + Facturen". The feature itself does not exist yet.

### Goals
- From finished work to a sent invoice in a few clicks, and in bulk.
- Tax-office proof:
  - a continuous number series per company;
  - every required field;
  - VAT per rate;
  - reverse charge;
  - credit notes instead of edits.
- An issued invoice is frozen: a data snapshot, plus the PDF and UBL exactly as issued, with a hash.
- A reliable *Te factureren* list, computed from the sources, that shows the legal deadline.
- Each invoice is booked in the company's package under Lavoro's number, with the same amounts to the cent.
- Shaped to EN 16931 from day one, so Peppol only adds a way to send. Peppol matters for:
  - government buyers now;
  - Belgian buyers;
  - Dutch B2B from 1 July 2030.

### Non-goals
- **Bookkeeping itself:** ledger, VAT return, ICP return, bank reconciliation. The package does that. A customer without a package gets an export for its accountant (§18).
- **Out of scope:**
  - foreign currency;
  - self-billing;
  - the kasstelsel;
  - margin schemes;
  - VAT abroad. Work on property in another country is flagged and refused.
- **Quotes from companies other than the main company.** Quotes keep printing the main company; that is a separate change.
- **Internal settlements between companies in one fiscal unity.** Refused with an explanation for now; later work.

### Anti-goals
- An issued invoice whose content can still change.
- Billing the same material, hour, period or instalment twice. That includes:
  - two Lavoro invoices for the same thing;
  - an invoice plus the old *Verstuur naar…* path;
  - a *Dienst* line plus an hours line.
- An invoice that closes a werkbon that is still being worked on, or that locks a mechanic out of an unfinished job.
- A number that is reused or skipped, or that the company's package cannot take.
- A booking whose amounts differ from the invoice without anyone being told.
- Invoices that can no longer be read or exported after the customer leaves Lavoro.

## 2. Decisions

**D1: Lavoro owns the invoice (approach A).** Lavoro numbers, renders, archives and sends the invoice. It then books it in the company's package as a sales invoice that has already been issued.

Rejected:
- **B: the package invoices.** Every rule would have to be translated six times, and customers without a package would get nothing.
- **C: a setting to choose A or B.** It doubles the paths that must never invoice twice.

**What this means for today's path.** A customer with the module has one way to bill. While the module is on:
- the connection setting *Werkbonnen* (verkooporder, conceptfactuur or definitieve factuur) is not offered;
- the *Verstuur naar…* button is not offered for werkbonnen;
- the server refuses both, not just the screen.

Werkbonnen already sent that way (`sent_to_administration`, or an `external_invoice_no`) never enter *Te factureren*.

## 3. Rules the module enforces

The sources are in the research notes of both revisions. ⚠ marks a point that rests on practice or interpretation, not on a primary text.

1. **Content (art. 35a Wet OB).** Issuing is refused while anything below is missing, and the refusal names the field.
   - **Seller:** name and address.
   - **Seller's btw-id:** the company that supplies. In a fiscal unity, that member's own btw-id.
   - **KvK number** (art. 27 Handelsregisterwet).
   - **For a BV or NV:** also the statutory name and seat (art. 2:186 BW).
   - **Buyer:** name and address. Also the buyer's btw-id for reverse charge and intra-EU supplies.
   - **Invoice date** and a unique consecutive number.
   - **What was supplied** and how much.
   - **Delivery date** or period.
   - **Amounts:** net amount per rate, unit price, and any discount not already in the unit price.
   - **VAT rate and VAT amount.**
   - A trade name may be used if it is registered with the KvK.
2. **When to invoice.**
   - **B2B:** no later than the 15th of the month after the supply.
   - **Advance invoices:** before the advance falls due (art. 34g).
   - **From 2030 (draft bill):** 10 days after the supply, and 10 days after month-end for a collective invoice. So the deadline is a profile per company, defaulting to today's rules.
   - **Consumers:** there is no obligation to invoice. The module still always issues a full invoice, because the ISDE subsidy needs one.
3. **Numbers.**
   - Consecutive per company "in one or more series", and never used twice.
   - A yearly restart is fine when the year is part of the number.
   - A prefix is part of the number. Use the full string everywhere: PDF, UBL BT-1, booking and payment reference.
   - A number that was assigned but never issued must be traceable with its reason. Here that cannot happen by construction (§7).
   - The fine for breaking these rules is up to €6,709 (art. 67ca AWR).
4. **Corrections.**
   - Nothing changes after issuing.
   - A credit note is an invoice: it is numbered, refers to the original and says what changed.
   - Crediting part of the lines is allowed.
   - It repeats the original's regime text. ⚠ On a reverse-charge credit note that means "btw verlegd" and the buyer's btw-id.
   - It counts in the period of its own date. For intra-EU supplies it goes into the ICP report of that period, as a negative amount.
   - In UBL it is a `CreditNote` of type 381 with a `BillingReference`. Never type 384: Peppol allows that only between German or Slovak parties.
5. **VAT.**
   - **Rates:** 21%, 9% and 0%.
     - No rate changes on 1 January 2027.
     - Solar panels on or near a home stay at 0%.
     - ⚠ Home batteries stay at 21%.
   - **Domestic reverse charge** (*btw verlegd*, art. 12(5) Wet OB, art. 24b Uitv.besluit) applies only when all three hold:
     1. the customer is itself a contractor for this work, towards its own client;
     2. our work is physical work on immovable property (installing, maintaining, repairing);
     3. no exclusion applies, such as more than 50% done in the workshop, movable items, machines, or design.

     Machine maintenance is never reverse charge. The same maintenance ordered by the building owner is charged at 21%.

     The invoice shows "btw verlegd", the buyer's btw-id, and no VAT amount.

     It is never applied silently: the person answers the three questions, and the answers are stored (§5.3).
   - **Intra-EU B2B:**
     - Goods (category K) and services (AE) are treated differently, and the packages need separate codes for them.
     - The buyer's btw-id is checked in VIES (phase 3).
     - Work on property abroad is taxed in that country, so it is refused.
   - **Other categories:** export goods (G), services outside the EU (O), exempt (E), and the small-business scheme KOR (no VAT, with a text).
   - **Rounding:** VAT is calculated per category over the sum of the line net amounts, and rounded once. The Belastingdienst accepts per line or on the total if done consistently; Peppol rule BR-CO-17 requires this method.
   - **Between members of one fiscal unity:** no VAT and no invoicing obligation. VAT shown on such an invoice anyway becomes owed (art. 37). Such invoices are refused (§4.4).
6. **Advance and instalment invoices** are real invoices with VAT; the invoice date is the VAT moment.
   - Contracts billed in advance: VAT is due on the invoice date.
   - A contract that ends early is credited pro rata.
7. **Wet ketenaansprakelijkheid.** An invoice to a main contractor shows the contract reference, the period, the project and the G-account split (phase 3).
8. **Payment.**
   - **B2B term:** 30 days if nothing is agreed, at most 60 days. Longer only if it is agreed and not grossly unfair.
   - **A large company paying an SME:** at most 30 days.
   - **Statutory interest** from 1 January 2027: commercial 10.9%, consumer 5% (was 10.4% and 4%).
   - **Collection costs (WIK):**
     - Consumers first get a free 14-day letter that names the costs.
     - B2B: €40 is owed without a reminder.
   - The EU Late Payment Regulation is being withdrawn, so nothing changes.
9. **Consumers.**
   - An advance above 50% on a consumer sale is not allowed (7:26(2) BW). This also covers goods that still have to be made. The quote's *vóór de start* cap (AVIC 25%, NVKL 35%, law 50%) already enforces it.
   - **ISDE subsidy:**
     - The invoice needs the meldcode, brand and type, and the installation date. For insulation: m², thickness, Rd value and material.
     - A proof of payment is also needed. It is a separate document, never an edit of the invoice (phase 3).
10. **Retention.**
    - **How long:** at least 7 years for the installer (art. 52 AWR). The 10-year rule for property applies to the owner, but the Belastingdienst's short page says 10 years for "facturen over onroerende zaken" ⚠. So everything is kept for at least 10 years.
    - **In what form:** the files as they were sent (PDF and UBL), with a hash. A re-render is only a view, never the archive.
11. **E-invoicing.**
    - **Government buyers:** Peppol BIS 3 or NLCIUS, now. For the Rijk: one purchase order number, the buyer's OIN, and our KvK number.
    - **Belgium:** B2B Peppol has been mandatory since 1 January 2026 between Belgian businesses. Suppliers from outside Belgium are still out of scope.
    - **Netherlands:** domestic B2B e-invoicing from 1 July 2030, reporting from 1 July 2031. The draft bill also:
      - makes the buyer's btw-id mandatory on domestic invoices, so business customers' btw-ids are collected now;
      - stops counting an e-mailed PDF as an e-invoice.
    - **Peppol artefacts** change every May and November. Current: 3.0.21 plus hotfix 3.0.22.
12. **Bank account.**
    - Since 9 October 2025 the payer's bank checks the name against the IBAN (Verification of Payee), so the exact account holder name is printed.
    - From 2030 the invoice must name the supplier's own account, so each company needs its own IBAN.

## 4. Companies

### 4.1 What exists
The `companies` table is edited under Organisatie → Bedrijf, by admins only. It holds name, address, KvK, btw-nummer, IBAN, contact details, two logos and `is_main`.

Nothing in the app links to a company. These all use `Company::main()`: every PDF, the letterhead, the mail frame and signature, quotes, and the sender name. `CompanyController::destroy` deletes a company without any check.

### 4.2 What the module adds
- **New fields on Company.** These are not module-only: art. 2:186 also applies to quotes and letters.
  - `legal_name`: the statutory name, when it differs from the name in use.
  - `seat`: the statutory seat.
  - `bank_account_holder`: the exact account holder name, for Verification of Payee.
  - `bic`.
- **Delete guard.** A company with invoices, number series or a bookkeeping connection cannot be deleted; it gets the usual *nog in gebruik* refusal. Switching the main company changes nothing that was already issued.
- **Invoicing settings per company**, in module tables (§6.2):
  - number series;
  - default payment term;
  - deadline profile;
  - sender name and address;
  - mail texts;
  - KOR;
  - fiscal unity group;
  - Peppol participant ID (phase 3).

### 4.3 Which company issues an invoice
This is resolved per billable item, nearest first, and can be changed on the draft:
1. the setting of the werkbon, its project or its contract, if set;
2. the setting of the factuurklant;
3. the main company.

One draft never mixes companies (§10). The choice is stored in the invoicing settings of the record (§6.2), not as a column on the werkbon, project or contract.

### 4.4 A customer that is one of the tenant's own companies
This is detected when the customer's KvK or btw-nummer matches one of the companies.
- **Same fiscal unity group:** issuing is refused with "geen btw en geen factuur binnen een fiscale eenheid".
- **Otherwise:** the normal path, including the reverse-charge check.

### 4.5 What several companies change outside invoicing
- **Letterhead.** `LetterheadRenderer` and its logo block take the company from the document instead of `Company::main()`. The mail frame and signature do the same for invoice mails.
  - One design per kind still serves every company, through the placeholders.
  - A design per company is phase 2.
- **Connections:** one per company per package (§15.6).
- Everything else keeps using the main company.

## 5. Money, VAT and units

### 5.1 Money
- **Storage.** New tables store whole cents (`*_cents`).
- **Conversion.** Materials, products, quotes and contracts hold decimal euros. They are converted once, when a draft line is made, through `Money`.
- **Read layer.** It recognises amounts only by `[Money::class, 'euros']` (`Fields::isEuros`, `Columns.php`). Add a cents format there, or the assistant shows cents as euros.
- **A line** holds:
  - `quantity`: decimal(12,3);
  - `unit_price_cents`;
  - `gross_cents` = round(quantity × unit price);
  - `discount_cents`;
  - `net_cents` = gross − discount.

  The discount is stored as an amount. That way the UBL rule "line net = quantity × price − allowance" holds exactly.
- **Lines copied from an accepted quote** take the quote line's net amount as it is. `QuoteLine::netCents` rounds the gross and the discount separately, so our own formula could differ by a cent; the agreed amount wins.
- **The werkbon's VAT boxes.** Two JavaScript `× 0.21` calculations on the werkbon (`ShowPage.vue:1373`, `MaterialsFinancialOverview.vue:171`) use different sets of lines today. Server-side totals replace them (`InvoiceTotals`: the rule of `QuoteTotals`, made general).

### 5.2 VAT codes (not module-only)
The table `vat_codes` holds `code`, `label`, `rate`, `category` (UNCL5305), `vatex` (the exemption reason code for UBL), `invoice_text`, `valid_from`, `valid_until` and `is_default`. A rate change is a new row, never an edit.

Seeded:

| Code | Category | Rate | Invoice text |
|---|---|---|---|
| 21 hoog | S | 21 | — |
| 9 laag | S | 9 | — |
| 0 nultarief | Z | 0 | — |
| Verlegd 21 / Verlegd 9 | AE | 0 (underlying 21 / 9) | "Btw verlegd" |
| EU goederen | K | 0 | "Intracommunautaire levering" |
| EU diensten | AE | 0 | "Btw verlegd naar de afnemer" |
| Export | G | 0 | "Export buiten de EU" |
| Diensten buiten EU | O | 0 | — |
| Vrijgesteld | E | 0 | the reason |
| KOR | E ⚠ | 0 | "Vrijgesteld van btw (KOR)" |

Reverse charge needs the underlying rate, because the packages book 21% and 9% separately (e-Boekhouden: `VERL_VERK` and `VERL_VERK_L9`).

`materials.vat_code_id` and `products.vat_code_id` are added; empty means the default code. They are not module-only, because the rate belongs to what is sold. Quote lines take the code from them too.

### 5.3 VAT regime of an invoice
**The regimes:** `domestic`, `consumer`, `reverse_charge`, `intra_eu` and `outside_eu`.

**How the regime is chosen.** Like the company (§4.3): werkbon → project → contract → factuurklant → `domestic`. The customer's default starts as `consumer` when the customer has no KvK and no btw-nummer. That is the rule quotes already use (`CreateQuoteAction`).

**Reverse charge.**
- `reverse_charge` is set on a project, contract or werkbon only through the three questions of §3.5. It is stored with the answers, who answered and when.
- A customer may carry "meestal verlegd" as a hint. The hint pre-selects the answers; it never sets the regime by itself.

**How the regime changes each line's VAT code:**

| Regime | Line | Becomes |
|---|---|---|
| Reverse charge | 21% | Verlegd 21 |
| Reverse charge | 9% | Verlegd 9 |
| Intra-EU | goods | K |
| Intra-EU | services (`is_service`) | EU diensten |
| Outside EU | goods | G |
| Outside EU | services | O |

### 5.4 Units
An invoice line carries the unit's name and a UN/ECE Rec 20 code. Material units, quote units and measurement units hold names only today.

Add a `unece_code` to each unit list. The default is `C62` (piece); hours use `HUR`. Issuing refuses a line whose unit has no code, because the UBL is always archived.

## 6. Data model

All tables go in the tenant database (`database/migrations/tenant/`). Code lives in `App\Domain\Invoicing`, models in `App\Models\Invoicing`. Those namespaces avoid clashes with the landlord's `App\Services\Invoicer`, `InvoiceNumbers`, `InvoiceUbl` and `App\Models\Central\Invoice`.

### 6.1 Invoices
**`invoices`**

| Group | Fields |
|---|---|
| Identity | `company_id`, `series_id` |
| | `number`: empty on a draft; unique across the tenant |
| | `kind`: `invoice` or `credit_note` |
| | `status`: `draft` or `issued` |
| | `payment_status`: `open`, `partial`, `paid` or `uncollectible`. "Over datum" is worked out from `due_on`, not stored |
| Parties | `customer_id`: the factuurklant, after `billing_customer_id` is resolved |
| | `ordered_by_customer_id`, `contact_id` |
| | snapshots `seller` and `buyer` (JSON, written when issued) |
| Dates and terms | `invoice_date`, `period_start`/`period_end` (whole invoice), `due_on`, `payment_term_days` |
| References | `buyer_reference`: the *Externe referentie* of the werkbon, or the project's |
| | `project_id`, `maintenance_contract_id`, `quote_id` |
| VAT | `vat_regime` |
| | `vat_regime_answers`: JSON snapshot of the answers from §5.3 |
| Totals | `net_cents`, `vat_cents`, `gross_cents`, `paid_cents` |
| Credit | `credits_invoice_id`: only on a credit note; several partial credits are allowed |
| Issuing | `issued_at`, `issued_by` |
| | `letterhead`: JSON snapshot of the design used |
| | `pdf_path`, `pdf_sha256`, `ubl_path`, `ubl_sha256` |
| Sending | `sent_at`, `sent_via` (`mail`, `download` or `peppol`), `send_error` |
| Text | `intro_text`, `footer_text`, `internal_note`, `language` |

**`invoice_lines`**
- `invoice_id`, `position`, `kind` (`item`, `text` or `heading`).
- `description`, `quantity`, `unit_label`, `unit_code`, `unit_price_cents`, `gross_cents`, `discount_percent`, `discount_cents`, `net_cents`.
- `vat_code_id`, plus snapshots of `vat_rate`, `vat_category` and `vatex`.
- `ledger_account_id`.
- `supply_date`, `period_start`, `period_end`. These are per line, because a collective invoice has several delivery dates.
- `billable_type`/`billable_id` and `billed_quantity`: the source (§8).
- `source_snapshot`: what the source said when the line was made. Issuing checks it against the source (§11).
- `credits_line_id`: on credit lines.
- `deducts_invoice_id`: on a final invoice that deducts an advance (phase 2).
- `extra`: JSON for the ISDE fields (phase 3).

**`invoice_vat_totals`**: `invoice_id`, `vat_code_id`, `category`, `rate`, `base_cents`, `vat_cents`. Written when issued. The PDF, UBL and booking all read it; nothing recalculates it.

**`invoice_payments`**: `invoice_id`, `amount_cents`, `paid_on`, `method`, `source` (`manual` or a connection id), `external_id`.

**Traits.** `Invoice` uses `HasActivities` and `RecordsHistory`. `InvoiceLine` sends its history to its invoice (`historyTimelines()`).

**Immutability.**
- Policies and Form Requests refuse first.
- A model guard refuses any change to an issued invoice or its lines, except `payment_status`, `paid_cents`, `sent_*`, `send_error` and `internal_note`.
- An issued invoice cannot be deleted:
  - there is no route for it;
  - `restrictOnDelete` on customer, company, series, VAT code and ledger account.

### 6.2 Invoicing settings
Settings are looked up per record, nearest first: werkbon → project → contract → factuurklant → company → tenant. The tenant level is `InvoiceSettings`, a typed facade over `GeneralSetting` like `QuoteSettings`.

`invoicing_settings` is a module table. Its `settable` morph points to a customer, project, contract, werkbon or company. Every column may be empty, which means "inherit".
- `company_id`: which company issues.
- `vat_regime`, `vat_regime_answers`, `vat_regime_by`, `vat_regime_at`.
- `payment_term_days`, `language`, `invoice_grouping` (§10).
- `buyer_reference`: on a project or contract.
- **Contract only:**
  - `invoice_interval`, which adds quarterly;
  - `auto_invoice`;
  - `covers` (§8.4).
- **Company only:**
  - `deadline_profile`;
  - `sender_name` and `sender_address`;
  - `kor`;
  - `fiscal_unity_group`;
  - `peppol_id`;
  - the mail and invoice texts.
- `not_billable_reason`: on a werkbon, for *Niet factureren* (§9.4).

These settings are shown as module blocks.
- Today module blocks exist only on customer, product and machine pages, and they hold text, date, yes/no and choice fields.
- Extend them to werkbon, project, contract and company pages.
- Let a block show a panel next to plain fields, such as the werkbon's invoices or a project's instalments.
- No module-specific `v-if` on those pages.

`project_billing_terms` (phase 2): `project_id`, `position`, `description`, `percent` or `amount_cents`, `before_start`, `trigger` (`date`, `milestone_id` or `manual`), `due_on`.

### 6.3 Series and counters (§7)
- `invoice_series`:
  - `company_id`, `name`, `pattern`;
  - `resets`: `never` or `yearly`;
  - `start_number`;
  - `for_credit_notes`: by default credit notes share the invoice series;
  - `is_default`.
- `invoice_counters`: `series_id`, `period`, `last_number`, unique on (`series_id`, `period`).

## 7. Numbering
- **When.** A draft has no number.
  - The number is assigned inside the issuing transaction: lock the counter row, then take the higher of the counter and the highest number issued in that series and period, plus 1. This is the landlord's `InvoiceNumbers` rule, ported.
  - The same transaction writes the snapshot and the files (§11). Either all of it commits or none of it does, so no number is ever lost.
- **Pattern.** Tokens `{year}`, `{yy}`, `{counter:N}` and literal text.
  - The default `{year}{counter:5}` gives `202700001`: digits only, 9 characters, accepted by every package.
  - `resets = yearly` requires the year in the pattern.
- **Unique across the tenant.** Two series may never be able to produce the same number, so the series form refuses patterns that could overlap.
  - Example: a second company gets `{yy}2{counter:5}` → `27200001`. That has 8 digits, so it can never equal one of the first company's 9-digit numbers.
  - A unique index on `invoices.number` is the backstop.
  - Why: search, payment references and the assistant find an invoice by its number alone, and AFAS requires numbers that are unique across all administrations of an environment.
- **Package limits.** Checked when the series is saved and again when issuing, against the company's booking connection:

| Package | Field | Limit |
|---|---|---|
| Exact Online | `EntryNumber` | digits only, ≤ 2,147,483,647, unique in the journal |
| AFAS Profit | `InId` | ≤ 12 characters, unique across the environment |
| SnelStart | `factuurnummer` | ≤ 25 |
| Business Central | `externalDocumentNumber` | ≤ 35 |
| e-Boekhouden | `invoiceNumber` | ≤ 50 |
| Moneybird | `reference` | free text |

- **Starting number.** A series can start at N, but only before its first issued invoice in that period. A company that invoiced from its package can then continue its numbering without colliding with numbers already used there.
- **Gaps** cannot arise. An integrity check still lists any gap: on the invoice settings page, and in a nightly job per tenant. Each gap gets a place to record the reason. A number is never reused.

## 8. What can be invoiced
**How much of a source is invoiced:** the quantity on issued invoices minus the credited quantity (`billed_quantity`, `credits_line_id`). Drafts reserve their quantities, so two drafts cannot take the same thing. One service, `Billables`, owns this rule.

### 8.1 Werkbon lines
| Source | Line | Price |
|---|---|---|
| Material line (`Materiable::booked()`; never product template rows) | the quantity in the booked unit (*2 doos*) | `Material::lineUnitPrice($line)` when the draft is made; the material's VAT and ledger account |
| Free line (`FreeformMaterial`) | quantity × description | typed on the draft. Issuing refuses €0 unless the line is marked *Geen kosten* |
| Product delivered by a task (`ServiceOrderTaskInstance.product_id`) | 1 × product | `products.retail_price`. Only with the setting *Producten van taken factureren*, default off, because these are often booked as materials too |
| Hours (`EventUserExecution`, one per technician per appointment) | worked hours | see 8.2 |
| Call-out fee | per appointment or per werkbon | see 8.2 |

**Which werkbonnen are listed by default:** closed ones (in a closing stage) that are not in the invoiced stage. An open werkbon can be invoiced by hand with *Tussentijds factureren*: that bills what is booked so far, and the werkbon stays open.

### 8.2 Hours and call-out fees
Many customers book *Arbeid* and *Voorrijkosten* as *Dienst* materials today, because that was the only way to send them to the package. Adding hours from the time registration as well would bill them twice. So:

- **Hours.** Setting *Uren factureren*:
  - `zoals geboekt` (default): only *Dienst* lines are billed. The draft shows the registered hours next to them, as information.
  - `uit de tijdregistratie`: worked hours per execution, priced with a labour service.
- **Labour service.** A `Material` marked *Dienst*, so it reuses price, VAT and ledger account, and no rate system of its own is needed.
  - There is a default per company, and a per-user override (for example *leerling*).
  - When the module is switched on, its price is taken from `quote_hourly_rate`.
- **Which hours.** The same figure as on the signed werkbon PDF: start to end minus the actual break, or minus the planned break if none was entered (`EventUserExecution::hoursWorked`, which the PDF, `AppointmentHours` and the exports all use).
  - Rounding is a setting, default none, so the invoice matches what the customer signed.
- **One appointment on two werkbonnen.** `Event` and `ServiceOrder` are many-to-many, but an execution is one source and is billed once.
- **Travel time:** off by default. `travel_time_minutes` defaults to 0, so "not filled in" and "none" look the same.
- **Call-out fee.** Setting: off, per appointment, or per werkbon, with its own service material. Default off.

### 8.3 Werkbonnen made from a quote
The link is `quotes.service_order_id`: one werkbon per quote. Add a `hasOne` on ServiceOrder. The accepted version is in the quote's snapshot.

- **Vaste prijs.** The quote covers the planned lines (`unforseen = false`) and the hours, so they are not billable. Billable:
  - the quote's *betaaltermijnen* (§8.5);
  - the stelposten settlement;
  - *extra* lines (`unforseen = true`), as meerwerk.
- **Nacalculatie.** The actual lines and hours, at the prices and discounts agreed in the accepted version.
  - The werkbon line must remember the quote line it came from. This needs a new origin reference: `context` is already taken, it says what on the werkbon a line was used for.
  - Lines without that reference take the catalogue price.
  - The quote's own lines that became free lines take their quote price.
- **Stelposten** (`is_provisional`). The final invoice shows, per stelpost, the budgeted amount, the actual amount and the difference. The actual amount is entered on the draft (phase 2).
- **A werkbon made from a signed quote PDF uploaded from outside** has no prices in Lavoro. It is billed on actuals, and the draft says so.

### 8.4 Contracts (phase 2)
- **Billing.** In advance, per period. The period is the contract's *prijsinterval*, or the module's `invoice_interval`.
  - `invoice_interval` adds quarterly.
  - *Aangepast (dagen)* bills per N days.
  - Amount = price × (invoice period / price period).
- **Next period.** It starts the day after the last invoiced, uncredited period of that contract. This is worked out, not stored.
- **Automatic drafts.** A daily job per tenant (`Tenancy::forEachReachable` plus `hasModule('invoices')`) makes drafts N days before a period starts (default 14). Only for contracts with `auto_invoice` switched on, like automatic werkbon generation.
- **Eenmalige kosten** (`one_time_price`): billed once, on the first invoice.
- **Price changes.** The period's amount is taken when the draft is made.
  - A change before issuing shows *oud → nieuw* on the draft, with *Bijwerken*.
  - A change after issuing applies from the next period, and the contract says from which period.
- **What the contract covers** (`covers`, also on contract templates):
  - `alleen de periodeprijs`: werkbonnen under the contract are billed in full;
  - `uren inbegrepen` (default): their materials are billed, their hours are not;
  - `alles inbegrepen`.
- **Ending.** *Opgezegd* has no date today.
  - When invoiced periods lie beyond the end, the module asks for an end date and offers a pro-rata credit draft.
  - Back to *Actief*: billing continues from the last invoiced period.
- **Moving to another customer.** Future periods go to the new customer. A credit note always goes to the buyer of the invoice it credits.
- **Amounts.** Contract amounts on drafts and invoices need `invoice.read`. On the contract page itself they still need `maintenancecontract.see_financials`.

### 8.5 Instalments: quotes and projects (phase 2)
- **Quotes.** An accepted quote's *betaaltermijnen* become instalment invoices.
  - Amount = the percentage × the quote total including VAT.
  - It is split over the quote's VAT rates in proportion.
  - The last term takes the remainder, so the terms add up to the quote total to the cent.
  - *Vóór de start* terms become advance invoices, issued before they fall due.
- **The last term** carries the rest, plus meerwerk and the stelposten settlement. There are no deduction lines: each term is its own share.
- **A project without a quote** gets terms with amounts, which can wait for a milestone or a date. A percentage of the *begroot bedrag* is not allowed: that is a budget, not a price.
- **An advance on Nacalculatie** (*voorschotfactuur*): the final invoice deducts it per VAT rate, with a reference (`deducts_invoice_id`).
- **Consumer quotes:**
  - Invoicing within the cooling-off period gives a warning, as making a werkbon does.
  - If the consumer withdraws after an advance invoice, that needs a credit note.
  - An accepted quote that has an invoice cannot go back to concept.

### 8.6 Free invoices
An invoice without a source can be made by hand.

## 9. Werkbonnen, locks and stages

### 9.1 The invoiced stage
- **What it means:** closed, and nothing left to invoice.
- **When an invoice moves a werkbon there:** only when the werkbon is in a closing stage and has nothing billable left. This happens inside the issuing transaction, because a listener that writes to the database runs inside it.
- **After a credit.** A credit that makes lines billable again moves such a werkbon back to the closing stage it had before. It stays closed for the mechanics and reappears in *Te factureren*.
- **The `external_invoice_no` field.** An invoice never writes it. With the module on:
  - it is shown read-only, next to links to the werkbon's invoices;
  - it leaves bulk edit;
  - it only means something for werkbonnen invoiced before the module.
- **Moving a werkbon to the invoiced stage by hand** (step bar, right-click, bulk) is refused while the module is on. The refusal points to *Factureren* and *Niet factureren*.
- **Search.** Searching werkbonnen on *factuurnummer* also finds Lavoro invoice numbers, through the invoice lines.

### 9.2 Locks
Something on an issued invoice that has not been credited cannot change or disappear. One check, `BillingLocks`, is used everywhere:

- **Materials.** Add "staat op factuur N" to `MateriableService::lockedBecause()`. That covers adding, changing and removing lines, and free lines. `BookMaterialsTool` reuses it.
- **Hours** (no lock at all today):
  - `EventExecutionController`: update, entering hours for someone else, *Vrijgeven*, transition;
  - cancelling a technician's part of an appointment;
  - deleting the appointment;
  - `RegisterHoursTool`.
- **Deleting:**
  - a werkbon (which also returns its stock);
  - a task, including *Open taken annuleren?* when copying;
  - a contract;
  - a project;
  - a material unit;
  - a ledger account;
  - a company;
  - a connection with booked invoices.
- **Moving** a werkbon with invoiced lines to another customer is refused.
- **How refusals are sent.** Refusals are `Refusal`s (422), never `back()->with('error')`. Then an offline save that is replayed after the invoice was issued shows *De server weigerde …* on the phone.
- **Drafts lock nothing.** They detect changes instead (§11).

### 9.3 Switching the module on
- **Setting *Factureren vanaf*** (a date). Werkbonnen closed before it, and contract periods before it, are not listed. A filter shows them once, for a clean-up.
- Werkbonnen with `sent_to_administration` or an `external_invoice_no` are never listed.

### 9.4 Niet factureren
- **Where:** on a werkbon, a line, an execution or a contract period.
- **How:** *Niet factureren* with a reason, such as *elders gefactureerd*, *garantie* or *coulance*. It is recorded through a signal.
- **Effect:** a closed werkbon with nothing left then moves to the invoiced stage.

## 10. Building drafts: *Te factureren*
- **The screen:** Verkoop → Facturen → *Te factureren*.
  - Billable items are grouped by company, then factuurklant, then werkbon, contract period or project term.
  - Filters: company, customer, period, kind, and *over de termijn*.
  - A badge marks items past the legal deadline (§3.2).
- **Grouping.** `invoice_grouping`, per customer, defaulting to the company's setting:
  - `per_werkbon` (default);
  - `per_project`;
  - `per_period`: one invoice per customer per month.

  Groups are always split by company and by VAT regime. Merging happens before issuing: one invoice, one number, a heading per werkbon. Never an invoice of invoices.
- **Bulk.** *Concepten maken* for the selection, with `LimitsBulkSelection` (500), `Signals::asBatch()` and `usePageSelection`.
- **One at a time.**
  - *Factureren* on a werkbon, project, contract or quote opens the draft for that source.
  - *Nieuwe factuur* opens a drawer (company and factuurklant) for a free invoice.
- **The draft page.**
  - Everything can be edited: lines, prices, VAT code, texts, dates, company and regime.
  - *Bijwerken uit de bron* pulls in what changed and shows *oud → nieuw*; never silently.
  - Deleting a draft is always allowed.
  - The line editor is the quote's, made into a shared component. Today `QuoteLineRow` is tied to the quote routes.
- **Defaults on the draft.** Recipient, payment term and buyer reference come from §6.2 and are shown on the draft.
- **Dashboard.** A *Te factureren* tile and an *Openstaand / over datum* tile, each for whoever has the right.

## 11. Issuing (*Definitief maken*)
`IssueInvoiceAction` does all of this in one transaction:
1. Lock the invoice.
2. Check. Each failure is a `Refusal` that names what to fix.
   - **The content required by §3.1:**
     - the company's legal details, IBAN and account holder;
     - the buyer's name and address;
     - the buyer's btw-id for reverse charge and intra-EU;
     - KvK and btw-nummer for a BV.
   - **The lines:** at least one item line, no unpriced free line, and every unit has a code.
   - **The sources:**
     - no source has changed since the draft was made (`source_snapshot`); otherwise *Bijwerken* first;
     - no source is already invoiced elsewhere, in case the reservation was bypassed.
   - **The booking connection:** the number fits its limits (§7), and every VAT code and ledger account is mapped there.
   - **The total:** ≥ 0 for an invoice, ≤ 0 for a credit note.
   - **Not allowed:** within one fiscal unity (§4.4), or work on property abroad.
3. Snapshot the seller (from the company), the buyer, the regime answers and the letterhead design.
4. Calculate and store `invoice_vat_totals` and the totals.
5. Assign the number (§7).
6. Render the PDF and the UBL from the snapshots, and store them with their sha256.
7. Move werkbonnen that are now fully invoiced (§9.1).
8. `Signals::dispatch(new InvoiceIssued($invoice))`.

**If rendering fails, nothing is issued and no number is used.**

**After commit**, listeners with `ShouldHandleEventsAfterCommit` book the invoice (§15) and, if chosen, send it (§14).

**In bulk**, *Definitief maken* runs the same action, one transaction per invoice. Refusals are listed per invoice.

## 12. Credit notes
- **Three ways to credit an issued invoice:**
  - **full:** every line negated;
  - **partial:** pick lines, and per line a quantity or an amount;
  - **a free amount** per VAT code.
- **Numbering.** The credit note starts as a draft and gets its number when it is issued.
- **Limits.** Credits per VAT code and per line never exceed what is left of the original. This is checked when issuing, under a lock on the original.
- ***Crediteren en corrigeren*** issues the full credit note and opens a draft copy of the original to fix.
- **What it copies and refers to.**
  - It copies the original's buyer, regime and regime text.
  - It refers to the original on the PDF (*Creditfactuur voor factuur N*) and in the UBL (type 381 + `BillingReference`).
  - The original shows the credit notes against it.
- **Amounts** are stored negative; the UBL `CreditNote` carries them positive.

## 13. Documents

### 13.1 PDF
- **A new letterhead kind `invoice`** (*Factuur*):
  - `LetterheadKind::invoice`;
  - an `InvoiceSheet` (`LetterheadDocument`) that takes every value from the invoice's snapshots;
  - a `LetterheadDefaults` entry;
  - `pdf/invoice.blade.php` and the legacy fallback.

  *Briefpapier* lists it automatically.
- **The fixed part of the page always prints:**
  - *Factuur* or *Creditfactuur*, number, date, delivery date or period, due date;
  - the buyer, with btw-id where required;
  - the lines: quantity, unit, unit price, discount, line total. Unlike quotes, invoices cannot hide columns;
  - the VAT table per code, with its texts, and the totals;
  - the payment line: IBAN, account holder, and the number as reference;
  - the credit reference.
- **The seller's legal details** are statutory name and seat, address, KvK, btw-id and IBAN.
  - The letterhead prints them when its saved design contains those placeholders.
  - Otherwise the renderer adds a legal line in the footer.
  - So a customer's design can never drop a required field.
- **Consumers.** Amounts per line including VAT may be shown as well; that is presentation only. The VAT table is always there.
- **Language:** Dutch now, English in phase 2.

### 13.2 UBL
- **Library.** `josemmo/einvoicing` (MIT licence; EN 16931 with a Peppol preset), instead of XML written by hand.
- **Formats.** Peppol BIS Billing 3.0 by default; NLCIUS for government buyers (phase 3).
- **`EndpointID`** for seller and buyer:
  - KvK (scheme 0106);
  - btw-id (9944);
  - OIN (0190), for government.
- **`BuyerReference`** is the buyer reference, else the factuurklant's number ⚠. Peppol rule R003 needs either a BuyerReference or an OrderReference.
- **Credit notes:** `CreditNote` of type 381, with `BillingReference`.
- **Tests** validate every generated document against the official Peppol artefacts. The version is pinned and updated every May and November.
- **The UBL** is archived for every invoice and attached to the mail.

## 14. Sending
- **Mail** goes through the tenant's transport.
  - **From:** the company's sender name and address. `ApplyTenantSender` leaves a From that the mail set itself alone.
  - The transport must be allowed to send as that address, so each company gets a *Testmail* button.
  - The PDF and UBL are attached, and the copy in the IMAP sent folder works as usual.
- **Recipient.** The factuurklant's *factuur e-mail*, else its general address. The source's contact person goes in CC (a setting). Recipients are shown, and can be changed, before sending.
- **Text.** A template in the invoice settings, with number, amount, due date and company. It is rendered in the e-mail letterhead frame with the invoice's company. Standard e-mails are not reused: they are appointment e-mails.
- **Failure.** The error is stored in `send_error`, the invoice stays issued, and a notification goes to whoever may send invoices.
- ***Downloaden*** counts as sent (`sent_via = download`).
- **Peppol** (phase 3): an access point as a connector (`SendsEInvoices`), with a participant ID per company.

## 15. Bookkeeping packages

### 15.1 Capabilities
- **New capabilities:**
  - `BooksSalesInvoices`: `bookSalesInvoice(BookedInvoiceData)` and `bookCreditNote(...)`;
  - `AttachesDocuments`, where the package can take attachments;
  - `PullsPaymentStatus`.
- **`BookedInvoiceData` is new,** because `SalesDocumentData` holds floats and a single VAT percentage. It carries:
  - the number, the company, the dates, and the due date plus the term in days;
  - the buyer reference and the customer link;
  - lines condensed per (ledger account, VAT code), with net cents;
  - VAT totals per code;
  - for a credit note, the original's number;
  - the PDF and UBL bytes.
- **Elsewhere:**
  - new `Area` and `Capability` cases, listed on the connection settings page;
  - the old *Werkbonnen* choice is hidden for customers with the module.

### 15.2 Per package

**Exact Online**
- **Booking:** `salesentry/SalesEntries`, in a journal reserved for Lavoro. `EntryNumber` is our number (digits only).
- **VAT:** our amounts are used, through `VATAmountFC` per line.
- **Credit note:** `Type 21` ⚠ negative amounts.
- **PDF:** Documents + DocumentAttachments, linked on the entry.
- **Payment status:** `sync/Cashflow/PaymentTerms` every 15 minutes, plus a nightly check against `ReceivablesList`.

**Moneybird**
- **Booking:** `external_sales_invoices`. `reference` is our number; contract lines carry `period`.
- **VAT:** Moneybird calculates it per rate. Compare after booking; undo and refuse when it differs.
- **Credit note:** a negative external invoice. Settling it against the original ⚠.
- **PDF:** `…/attachment`.
- **Payment status:** webhooks (`external_sales_invoice_state_changed`, `payment_registered`, `payment_destroyed`), plus a nightly `synchronization`.

**e-Boekhouden**
- **Booking:** REST v1 `POST /v1/mutation`, type 2, with `invoiceNumber`. One API token per administration. SOAP stays for the old path.
- **VAT:** e-Boekhouden calculates it from the code. Send rows per (ledger account, code), compare afterwards, and warn on a difference.
- **Credit note:** negative rows ⚠.
- **PDF:** not possible.
- **Payment status:** poll `/v1/mutation/invoice/outstanding`.

**SnelStart**
- **Booking:** `POST /v2/verkoopboekingen`, with `factuurnummer`.
- **VAT:** our amounts are used, through `btw[]` per rate.
- **Credit note:** a negative booking ⚠.
- **PDF:** `/v2/documenten/Verkoopboekingen`.
- **Payment status:** poll `/v2/verkoopfacturen` and read `openstaandSaldo`.

**AFAS Profit**
- **Booking:** `FiEntries` in a sales journal (`UnId`, `JoCo`). `InId` is our number.
- **VAT:** our amounts are used; the VAT lines are booked as sent.
- **Credit note:** debit and credit swapped.
- **PDF:** `KnSubject`, linked to the debtor and the invoice.
- **Payment status:** poll `Profit_Debtor_Invoices`.

**Business Central**
- **Booking under our number is not possible.** BC posts with its own number; ours goes in `externalDocumentNumber`, which BC's payment matching reads.
- **VAT:** BC calculates it. Compare the draft totals before posting, and refuse when they differ.
- **Credit note:** `salesCreditMemos`, applied to the invoice.
- **PDF:** `documentAttachments`.
- **Payment status:** poll `salesInvoices.remainingAmount` and `status`.

What else each package needs:
- **Exact:**
  - MajorLabel's app needs new OAuth scopes (financial, receivables, cashflow, documents), so existing connections must log in again.
  - ⚠ Limits are per division: 60 calls a minute, 5,000 a day.
- **Moneybird:**
  - The limit is 150 requests per 5 minutes per IP address, and all customers on Lavoro's server share it. So one throttle covers every Moneybird call, syncing included. Ask Moneybird for per-administration limits.
  - Send an `Idempotency-Key` on every write, and a new key after fixing a 4xx.
  - Never fall back to the first administration when a customer has several companies.
  - Moneybird adds the reverse-charge texts itself.
- **e-Boekhouden:**
  - There is no sandbox; use a free trial account.
  - Closed periods and package limits come back as refusals.
- **SnelStart:**
  - The regime is decided by the ledger account's function (`VerkopenOmzetOnbelastVerlegd`, `VerkopenExportBinnenEU`, `DienstverleningBinnenEU` and so on), not by the VAT code. So each VAT code maps to a (ledger account, btwSoort) pair.
  - The subscription key moves to MajorLabel's certified key, in config.
  - Scopes: `boekhouden:write`, `documenten:write`, `orders:read`.
- **AFAS:**
  - Debtors and the chart of accounts are shared by all administrations of an environment; journals are not.
  - A blocked period is a refusal. "Booking layout locked" is retried.
  - Check the debtor's VAT duty against the regime before booking, because AFAS does not.
- **Business Central:**
  - Book on Account lines, because Item lines move stock.
  - Refuse when the customer has *Prices Including VAT*.
  - Never call `postAndSend`.
  - ⚠ The accountant sees two numbers per invoice. A single number needs an AL extension per customer, which is out of scope.

### 15.3 Common rules
- **When booking runs:** in a queued job per invoice, after commit.
  - `IntegrationUnavailable` is retried.
  - A `Refusal` shows on the invoice (*Niet geboekt in Exact: …*, with *Opnieuw boeken*) and notifies whoever manages invoices.
- **Safe retries.** Before every booking, look the number up in the package; each one has a way to do that.
  - Same customer and amount: link it.
  - Different: refuse.

  So a lost answer can never book twice.
- **Mapping per connection:**
  - VAT codes: `integrationables` rows on `vat_codes`, chosen by a person from the package's list, never matched by percentage;
  - ledger accounts: as today;
  - plus the journal and administration options above.
- **Customer link.** `Synchronizer::ensureLinked` runs before booking. Where Lavoro may not create debtors (AFAS), issuing is refused with *koppel de klant eerst*.
- **Condensed lines.** The package gets one row per (ledger account, VAT code); the detail is in the attached PDF.
- **A connection set to *Actief = uit*:** bookings wait, and the invoice says so.
- **Deleting a connection with booked invoices is refused.** Its `integrationables` would cascade and lose the booking links. Deactivate it instead.

### 15.4 Ledger accounts
`invoice_lines.ledger_account_id` comes from the material, product or labour service, else from the company connection's default revenue account.

SnelStart and AFAS do not exchange ledger accounts today. Add `PullsLedgerAccounts` for both (`/v2/grootboeken` and `Profit_Accounts`).

### 15.5 Possible issue in today's path
⚠ SnelStart sales orders are sent with `verkooporderBtwIngaveModel: 'Inclusief'`, while the prices are excluding VAT. Check this in a test administration (§24).

### 15.6 Several companies
- **The connection table.** Add `integration_connections.company_id`; empty means the main company. The unique key becomes (`connector`, `company_id`) instead of `connector`.
- **Find connections by id, not by connector name.** That changes:
  - `IntegrationStoreRequest`;
  - `IntegrationOAuthController` (session and lookup);
  - `PullIntegration`;
  - `ImportTenantSettings`.

  The settings page shows one card per connection, and its label names the company.
- **Logins per package:**
  - Exact divisions and Business Central companies sit under one login;
  - Moneybird administrations ⚠;
  - AFAS administrations share one token, with a `UnId` per connection;
  - e-Boekhouden and SnelStart need a token or key per administration.
- **Exact's refresh token.** Exact replaces it on every renewal, and the lock is per connection. Either:
  - each company's connection logs in on its own ⚠, or
  - connections share one token record with one lock.
- **Exchanging customers, materials and ledger accounts** runs on one *leading* connection per package. The other companies' connections only create debtors when needed, and book invoices. AFAS debtors are shared anyway.
- **One chart of accounts in Lavoro** (`ledger_accounts.code` is unique).
  - Every administration must use the same codes for the accounts Lavoro books on.
  - Otherwise booking refuses and names the account.
  - An override per connection is later work.
- **`ServiceOrderSender`**, for customers without the module, keeps sending only to the main company's connections.

## 16. Payments, reminders, interest
- **Phase 1:**
  - payments registered by hand; partial payments are allowed;
  - *Oninbaar*, which keeps the due date plus 1 year for reclaiming the VAT.
- **Phase 2:** payment status from the package (§15.2) writes `invoice_payments`, keyed by the package's payment id.
- **Phase 3:**
  - **Reminder schedule:** per company, with an override per customer. B2B and B2C are handled apart:
    - consumers first get the free 14-day letter that names the WIK costs;
    - collection costs follow the WIK scale, minimum €40.
  - **Statutory interest:** from a table with dates (10.9% and 5% from 1 January 2027).
  - **`invoice_reminders`** stores what was sent.
  - **A *betaalbewijs* for consumers** (ISDE), as a separate document.

## 17. Module, permissions, assistant, lists
- **Module `invoices`:**
  - routes use `tenant.module:invoices`;
  - policies check `licensed()` again;
  - the menu item *Verkoop → Facturen* carries `"module": "invoices"`;
  - scheduled jobs check `hasModule('invoices')`;
  - notifications answer `module()`.
- **Permissions:**
  - `invoice.read`, `invoice.create`, `invoice.issue`, `invoice.credit`, `invoice.send`, `invoice.register_payment`, `invoice.manage_settings`.
  - Each needs a tenant migration and a central `seat_permission_rules` row; none is allowed on a field seat.
  - `invoice.read` shows the buyer's btw-nummer on the invoice without `customer.see_sensitive`, because it is printed on it.
  - Form Requests call `InvoicePolicy`.
- **Signals** (`app/Domain/Signals/Invoices/`):
  - `InvoiceDrafted`, `InvoiceDraftDeleted`, `InvoiceIssued`, `InvoiceSent`, `InvoiceSendFailed`;
  - `InvoiceBooked`, `InvoiceBookingFailed`;
  - `CreditNoteIssued`;
  - `InvoicePaymentRegistered`, `InvoicePaid`, `InvoiceMarkedUncollectible`;
  - `SourceMarkedNotBillable`, `VatRegimeDecided`.

  `activityContext()` puts each one on the customer and on every werkbon, contract and project on the invoice, with `requiredPermission('invoice.read')`. The manual's list of what appears on a customer's timeline gains invoices.
- **Assistant: no bespoke tools.**
  - `Invoice` gets a policy with `viewAny`, a noun, plural and screen in `RecordKinds`, and its history subject in `SearchActivityTool::SUBJECTS`. `ReadLayerCoverageTest` and `ReadLayerLeakTest` cover it.
  - Every button is a route with a Form Request, so `perform_action` reaches drafting, issuing, sending and crediting, with its usual confirmation. The confirmation states the number and that the invoice can only be credited afterwards.
  - Issuing is not an exception like a signature: it is an ordinary act a user may hand to the assistant.
- **Lists.** The invoice list and *Te factureren* use `SortsList` and `SortableColumnHeader`.
  - **Filters:** company, status, payment status, *over datum*, customer, period.
  - **Bulk actions** (*Definitief maken*, *Versturen*): `usePageSelection`, `LimitsBulkSelection`, `Signals::asBatch()`.
  - **Bulk field edits on drafts** (invoice date, payment term): `EditsFieldsInBulk` and `BulkEditBar`.
- **Search.** The search window finds invoices by number and customer.

## 18. Retention, export, leaving
- **Issued invoices are never deleted.** The PDF and UBL are kept as issued, with their sha256, for as long as the customer uses Lavoro (at least 10 years).
- **Export for the accountant** (phase 1; essential for customers without a package). Per company and period:
  - a spreadsheet of invoices with VAT per code (a sales journal);
  - a ZIP of the PDFs and UBLs.
- **Leaving.** `TenantProvisioner::destroy` has no guard today. A customer with issued invoices gets the export first. The panel records that it was handed over before the delete request can be confirmed (phase 2).

## 19. Manual
**The new chapter.** *Facturen* comes right after *Offertes* and opens the same way ("Facturen zijn een extra module…"), in the *je*-form.

**Chapters that change** when the module ships (line numbers in `docs/guide/handleiding.md` as of today):

| Lines | Chapter | What changes |
|---|---|---|
| 3, 18, 24, 31, 33 | Introduction and menu | |
| 85–103 | Dashboard | |
| 169–188, 204 | Customers | *Factuurklant* (fix "facturatieklant" in 169 and 301), the invoicing block, history |
| 220–307 | Werkbonnen | stages, *Factureren*, the Administratie tab, deleting and reopening, search and bulk |
| 327–331 | Offline | |
| 598–606 | Hours | |
| 618–672 | Contracts and prices | |
| 682–698 | Materials, units, ledger accounts | drop "wordt nu nog nergens gebruikt" |
| 714–733 | Products | |
| 735–789 | Projects | |
| 791–888 | Quotes | |
| 911–917 | Timeline and notifications | |
| 943–1012 | Rights and field seats | |
| 1043–1054 | Companies, letterhead, settings history | |
| 1058 | Background jobs | |
| 1062–1081 | Koppelingen | |
| 1085 | E-mail | |
| 1126–1160 | Assistant | |

**Words, as the manual uses them:**
- *factuurklant*;
- *conceptfactuur*, *definitieve factuur* / *definitief maken*, *creditfactuur*;
- *betalingstermijn* (days), as opposed to *betaaltermijnen* (instalments);
- *voorschotfactuur*, *eindafrekening*;
- *over datum*, never *vervallen* or *verlopen*;
- *Dienst*, *extra* (onvoorzien), *voorrijkosten*, *uurtarief*;
- *Vaste prijs* / *Nacalculatie*, *stelpost*;
- *Externe referentie*;
- *Bedrijf* / *hoofdbedrijf*, *Briefpapier*;
- *grootboekrekening*, *btw-code*.

## 20. Phasing
**Phase 0: groundwork.** None of this is module-only; all of it is useful without the module.
- VAT codes, and VAT per material and product.
- Company: legal name, seat, account holder, BIC, and the delete guard.
- Bookkeeping connections per company.
- The letterhead and mail frame take a company.
- Module blocks on werkbon, project, contract and company pages.
- UN/ECE unit codes.

**Phase 1: core.**
- Number series and counters; invoicing settings.
- *Te factureren* for werkbonnen:
  - materials with units;
  - free lines;
  - the hours and call-out settings;
  - task products.
- Free invoices.
- Issuing, with PDF and UBL; the letterhead kind; mail per company.
- Credit notes; payments registered by hand.
- Stages, locks, *Niet factureren* and *Factureren vanaf*.
- Booking to the first two packages (§22).
- The export for the accountant.
- Permissions, signals, read layer, lists, dashboard tile and notifications.
- The manual.

**Phase 2: recurring work and agreed prices.**
- Contracts.
- Quote instalments, Vaste prijs, Nacalculatie prices and stelposten.
- Project terms and advances.
- Collective invoices per period.
- Payment status from the packages.
- The other four packages.
- A letterhead per company.
- English.
- The export when a customer leaves.

**Phase 3: collecting and e-invoicing.**
- Reminders, WIK and interest.
- VIES.
- Peppol: sending, and government buyers with NLCIUS.
- The G-account split.
- ISDE fields and the *betaalbewijs*.

**Phase 4: later.**
- SEPA direct debit, with mandates.
- The ICP export.
- Quotes on the shared numbering, and quotes per company.

## 21. Calls made (please check)
- **Money:** whole cents in the new tables, plus a cents format in the read layer.
- **Numbers:**
  - Drafts have no number. Issuing renders the files inside the transaction, so a number is never lost.
  - Numbers are unique across the tenant.
  - The default pattern `{year}{counter:5}` is digits only and fits every package.
  - Credit notes share the invoice series.
- **Which company issues:** werkbon → project → contract → customer → main company, and it can be changed on the draft.
- **VAT:** VAT codes and VAT per material and product are not module-only. The customer's regime and the reverse-charge answers are module data.
- **Nothing billed twice:** *Uren factureren* defaults to `zoals geboekt`; the call-out fee and task products default to off. Customers who book labour as *Dienst* today are not billed twice.
- **Contracts** default to `uren inbegrepen`: the materials of contract werkbonnen are billed, their hours are not.
- **The invoiced stage** means "closed and nothing left". Invoices never close a werkbon, and moving a werkbon there by hand is refused.
- **Instalments:**
  - Quote instalments have no deduction lines.
  - Deductions are only for advances on Nacalculatie.
- **The assistant** may issue invoices, with its normal confirmation.
- **Bookkeeping:**
  - One leading connection per package exchanges customers and materials.
  - There is one chart of accounts.
- **Business Central:** two numbers per booking, accepted.

## 22. Questions for you
1. **Which two packages first?** It depends on how many of your customers use each one. My guess is Exact Online and Moneybird: both take our number, and both log in through MajorLabel's own app.
2. **Where do customers with several companies keep their books?** Either in one bookkeeping environment (Exact divisions, AFAS administrations) or in separate accounts. That decides whether shared logins (§15.6) are needed in phase 1.

## 23. Open for the builder
- **Per package:** confirm the ⚠ items in a test administration:
  - negative amounts for credit notes;
  - Exact's `DueDate`;
  - Moneybird's settlement and allowed attachment types;
  - whether two Exact logins by one user work.
- **Unit price precision:** cents, or 4 decimals for prices per kWh or per metre.
- **The series form:** how it proves that two patterns cannot overlap.
- **UBL:** the exact fallback for `BuyerReference`.
- **KOR:** category E or O in the UBL.
- **Module blocks:** where a block shows a panel instead of fields.

## 24. Found along the way (not part of this module)
- **Landlord invoices page leaks credentials.** `Landlord/InvoiceController::invoices` sends the whole `Tenant` model to the browser, including `tenancy_db_username` and the decrypted `tenancy_db_password`. `Tenant` has no `$hidden`.
- **SnelStart sales orders** ⚠: VAT input is set to `'Inclusief'` while the prices are excluding VAT (§15.5).
- **`docs/development/integrations.md` is out of date on AFAS.** It says AFAS has no standard GetConnectors and that the order reference field is unknown. Both are answered: there are `Profit_*` GetConnectors, and the field is `RfCs` on FbSales.
- **Quote instalments may not add up.** `PaymentSchedule::withAmounts` rounds each term from the gross amount on its own, so the terms may not add up to the total.
