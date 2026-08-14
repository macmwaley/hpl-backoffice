# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Housewife's Paradise Limited (HPL) backoffice — a quotation and pro forma invoice dashboard replacing HPL's current Excel-based workflow (two branches, one shared product catalogue). Built on Laravel 13 (PHP ^8.3). Full requirements live in `docs/` (PruidWorks Studio) — `PRD_HPL_Backoffice.md`, `Build_Plan_HPL_Backoffice.md`, and per-milestone specs (e.g. `M2_Spec_HPL_Backoffice.md`) as they're added. These are now in-repo, not external references — re-read them if this file feels stale, since they're the source of truth this summarizes.

**M2 (Client Management & Quotation Creation Flow) is complete** — see "M2: what's built" below. **M1 (Foundations: auth, roles/permissions UI, branch/user management) was never built as its own milestone** — the domain schema, models, and policies exist, but there's no login system (Breeze isn't installed), so `auth` middleware currently throws "Route [login] not defined" for a real unauthenticated visit rather than redirecting cleanly. M3 (Pro Forma) and M4 (Delivery Note) haven't been started beyond what M2 step 7 touches (ProformaInvoice creation via conversion).

Production target: `backoffice.housewifesparadise.com`, deployed via cPanel, with its own dedicated database — fully separate from HPL's WordPress/WooCommerce sites (`housewifesparadise.com`, `samsungbrandstore.co.ke`). No live sync with WooCommerce in v1; catalogue is seeded via manual CSV import (Phase 2) or manual dashboard entry. Tax invoicing/receipting/bookkeeping stay in HPL's existing system — this app's terminal document is the Pro Forma Invoice.

### Stack decisions (per Build Plan)

- **Frontend:** Blade + Livewire, not a separate SPA — chosen because cPanel shared hosting typically has no persistent Node process, so everything must ship as a single PHP/Laravel deployment. Use Livewire for the CRUD/tabular dashboard screens (quotes, catalogue, user management); Alpine.js is the fallback for lighter interactivity that doesn't need a full component round-trip.
- **Database:** MySQL, both locally and in production (matches cPanel). Local dev connects to a dedicated `hpl_backoffice` MySQL database/user (credentials in `.env`, not committed). The PHPUnit suite still runs against in-memory SQLite for speed (see `phpunit.xml`) — that's a deliberate, separate choice from the dev DB and doesn't need to track it.
- **PDF generation:** `barryvdh/laravel-dompdf` planned, with `spatie/laravel-pdf` (headless-Chrome) as the fallback if dompdf can't hit the fidelity bar for the existing branded letterhead/VAT-table layout. Neither is installed yet — prototype against one real quote layout before committing.
- **Auth:** Laravel Breeze (minimal footprint) — not Jetstream, since the role set is small and fixed.
- **Authorization:** Laravel Policies/Gates mapped directly to the five roles above, not a generic permissions package.
- **Primary keys:** UUIDs on all domain tables (not auto-increment integers).

### Branches

Two branches, referenced everywhere by a short code used in document numbering:
- `CBD`
- `2RV` (Two Rivers Mall)

### Roles & permissions

Five roles, enforced at the application layer. Key asymmetries to preserve:

| Role | Doc visibility scope | Create Quote/Pro Forma | Edit/void docs | Manage users | Manage catalogue |
|---|---|---|---|---|---|
| Director | All branches | ✓ | ✓ any | ✓ | ✓ |
| IT Officer | All branches | ✓ | ✓ any | ✓ | ✓ (primary day-to-day catalogue manager) |
| Branch Manager | Own branch only | ✓ | ✓ own branch | Own branch staff only | ✓ full rights (backup to IT Officer) |
| Sales Staff | Own documents only | ✓ | Own docs only, before conversion | ✗ | View/search only |
| Storekeeper | Own branch | ✓ Quote/Pro Forma + ✓ Delivery Note/Goods Issued | Own docs only | ✗ | View only |

- The product catalogue is single/central, shared across both branches — never per-branch.
- Every document (and every status change) records creator, branch, and timestamp — this feeds an audit log and must not be optional.

### Authorization

Implemented per the Authorization Policy Spec (companion doc to the PRD/Build Plan). Key pattern: `App\Providers\AppServiceProvider::boot()` registers a `Gate::before` that short-circuits to `true` for `director`/`it_officer` on every ability — so individual policies in `app/Policies/` only ever need to encode the *restricted*-role rules (Branch Manager/Sales Staff/Storekeeper), never a "is this a director?" check. Policies resolve to models by Laravel's standard naming convention (`App\Policies\{Model}Policy` ↔ `App\Models\{Model}`) — no manual registration needed.

- `QuotationPolicy`, `ProformaInvoicePolicy`, `DeliveryNotePolicy` share one shape: `view`/`update` check `branch_id` match for Branch Manager, `created_by` (or `issued_by` for Delivery Notes) match for Sales Staff/Storekeeper; `update` additionally requires the document still be in an editable status (`draft` for Quotations/Delivery Notes; `draft`/`sent` for Pro Formas).
- List filtering (which documents a role sees) is **query scoping in the controller/service layer, not the policy** — policies only gate single-record actions. See the spec's `match(true)` snippet for the expected shape.
- `ProformaInvoicePolicy::convert()` is gated against the **source Quotation's `view` rule** (branch/creator ownership) plus `status === 'accepted'` — deliberately not the Quotation's `update` rule, which requires `status === 'draft'` and would make conversion permanently unreachable if chained with the 'accepted' requirement. (The original spec called for `update`; this was a bug in that spec, caught and fixed during implementation.)

### Reopening a terminal document (resolved decision)

`Gate::before` still grants Director/IT Officer every ability unconditionally, including plain `update` — so `$director->can('update', $fulfilledProforma)` is `true` **by design**, not an oversight. What changed: editing a document in a terminal status (`voided` for Quotation/DeliveryNote; `voided` or `fulfilled` for ProformaInvoice) must go through **`App\Services\DocumentReopenService::reopen()`**, not a plain `->update()` call. That service, not the `update` ability, is what actually enforces the restriction:

- Requires a non-empty reason (throws `InvalidArgumentException` otherwise) and rejects documents that aren't actually in a terminal status (also `InvalidArgumentException` — the normal update flow is for those).
- Re-checks authorization via a dedicated `reopen` ability (`QuotationPolicy`/`ProformaInvoicePolicy`/`DeliveryNotePolicy::reopen()`, each hardcoded to `false` — the only path to `true` is the same `Gate::before` bypass, so Branch Manager/Sales Staff/Storekeeper are hard-blocked with **no** branch/creator exception, unlike `view`/`update`/`void`). Denial throws `AuthorizationException`.
- On success: persists the reason to a `reopen_reason` column (added on `quotations`, `proforma_invoices`, `delivery_notes`), applies any field changes passed alongside it, and writes an `audit_log` row with `action` = `reopened_{status}` (e.g. `reopened_fulfilled`, `reopened_voided`) — distinct from a generic `updated` entry, with the reason and prior status captured in `meta`.

This resolves what was previously an open conflict between the Policy Spec and the Test Case Matrix over whether a fulfilled Pro Forma should be immutable even for Directors — the bypass stays exactly as specified, but silent edits to closed documents are no longer possible; every one is deliberate and distinctly logged. See `tests/Feature/Services/DocumentReopenServiceTest.php`.

**Required pattern for every status-transition controller, not just Quotation's:** `QuotationPolicy`/`ProformaInvoicePolicy`/`DeliveryNotePolicy::void()` all now reject terminal statuses (Quotation: `rejected`/`expired`/`voided`/`converted`; ProformaInvoice: `expired`/`voided`/`fulfilled`; DeliveryNote: `voided`) — but that check alone is **not sufficient** once a controller exists. `Gate::before` grants Director/IT Officer on ability name alone, so it never calls the policy method for them at all, meaning any status guard written only inside a policy method is invisible to those two roles. `QuotationController` (M2 step 5) demonstrates the fix: `ensureStatus()`/`ensureNotTerminal()` run as independent checks *before* `authorize()`, so Director/IT Officer are blocked from re-triggering a transition (most importantly, voiding an already-terminal document) exactly like every other role. **When building the Pro Forma controller (M3) and Delivery Note controller (M4), copy this pattern — an independent status guard ahead of `authorize()` on every transition endpoint, not just reliance on the policy.**

**The same bypass reaches `@can` in Blade views, not just controllers — found via live LAN testing, not a test.** `quotations/show.blade.php`'s action buttons were gated with `@can('accept', $quotation)` etc. alone; since `Gate::before` grants Director/IT Officer the ability on name alone, the policy's own FROM-status check never runs for them, so e.g. "Mark accepted" rendered even when the quotation was already `accepted` — clicking it hit the controller's `ensureStatus()` guard and threw a raw 403. Fixed by wrapping each transition button in the view with the same FROM-status condition the controller already enforces (`@if ($quotation->status === 'sent') @can('accept', ...) ... @endcan @endif`, etc.) — `Quotation::TERMINAL_STATUSES` (moved from a private controller constant to a public model constant) is now the single source of truth the void-button check and `QuotationController::ensureNotTerminal()` both read, so the two can't drift apart. **Any future show/index Blade view with `@can`-gated status-transition buttons needs this same independent per-button status guard, mirrored from whatever the controller already enforces — not just the controller-side fix.** Regression coverage: `tests/Feature/Http/QuotationControllerTest.php`'s `test_director_does_not_see_the_accept_button_on_an_already_accepted_quotation` and siblings assert the buttons are absent from the rendered HTML (not just that the POST would fail) — confirmed these fail against the pre-fix view by temporarily reverting it and re-running them.

**Every 403 now renders `resources/views/errors/403.blade.php`** (a standalone branded page, not `<x-app-layout>` — an error page shouldn't depend on the same nav/Livewire machinery that a broken request might be tangled up with), with a "Back to Dashboard" link, instead of a raw crash-looking page. Confirmed by hand for both `abort_if(..., 403, $message)` (shows the specific message, e.g. "This action requires status 'sent' (currently 'accepted')") and a genuine policy `AuthorizationException` (shows Laravel's default "This action is unauthorized.") — both exception paths converge on the same custom view.

- **Open item, not yet resolved:** whether Branch Managers get a branch-scoped view of the audit log. `AuditLogPolicy::viewAny` currently defaults to Director/IT Officer only, per the spec — confirm with the client before building the audit log UI.

Feature tests for every policy live in `tests/Feature/Policies/` (one file per resource, `RefreshDatabase` + in-memory SQLite), covering the Policy Test Case Matrix's per-role/per-resource cases. The matrix's cross-cutting "query scoping" cases (list filtering by role, and 403/404 on out-of-scope single-record fetches via real HTTP routes) are **not yet implemented** — there are no controllers or routes yet for them to test against.

### Numbering scheme

Single centralized, gapless sequence — this replaces HPL's drifting historical formats and is a hard requirement, not a cosmetic choice.

Format: `HWP-{BranchID}-{DocType}-{Sequence}-{MMYY}`, e.g. `HWP-2RV-QT-01-0626` = 1st Quotation at Two Rivers Mall in June 2026.

- Sequence resets **monthly, per branch, per document type**.
- Doc type codes: `QT` (Quotation), `PF` (Pro Forma Invoice), `DN` (Delivery Note / Goods Issued).
- Branch codes: `CBD`, `2RV`.

### Document statuses

| Status | Applies to | Meaning |
|---|---|---|
| Draft | Quote, Pro Forma | Created, not yet shared with client |
| Sent | Quote, Pro Forma | Shared with client (PDF exported/delivered) |
| Accepted | Quote | Client confirmed intent to proceed (precedes conversion) |
| Converted | Quote | Converted into a Pro Forma Invoice |
| Rejected | Quote | Client declined |
| Expired | Quote, Pro Forma | Past validity/expiration date without action |
| Voided | Quote, Pro Forma | Cancelled after creation, with reason logged |
| Fulfilled | Pro Forma | Order completed / handed to client's external invoicing process |

Delivery Notes use their own simple status set: Draft / Issued / Voided.

### Core entities & schema decisions

- **branches** — code (`CBD`/`2RV`, unique), name, address, phone, `paybill`, ~~`account_name`~~ (**unused as of PDF & Branding Amendments §7** — kept, not dropped, in case it's repurposed; see below). Fixed settings records, not retyped per document — this is what actually fixes a real error class from the old workbooks (a hardcoded, blank paybill/account block shipped to a client) — NOT the "YOUR NAME" text itself, which turned out to be correct (see below).
- **users** — `branch_id` (nullable — null means Director/IT Officer, both-branch scope), name, email, password, `role` enum (`director`, `it_officer`, `branch_manager`, `sales_staff`, `storekeeper`), `active`.
- **clients** — name, `type` enum (`individual`/`corporate`), `pin` (KRA PIN, corporate), phone, email, address, `tax_exempt` (boolean, default false).
- **products** — name, brand, model, category, `unit_price` (VAT-inclusive), `is_service`, `active`, `source` enum (`manual`/`csv_import`), `created_by`. Single shared table, not scoped per branch. **No image/photo field** — the historical template's `IMAGE` column is deliberately not reproduced in the PDF as a result.
- **quotations** — `doc_number` (unique), `branch_id`, `client_id`, `care_of` (nullable — per-document contact person, not on `clients`, since it can vary per quote for the same corporate client), `created_by`, `validity_days` (default 7), `quote_date`, `is_vat_exempt` (boolean, default false), `status` enum, `voided_reason` (nullable), `terms` (nullable text, pre-filled by the form with a computed default, staff-editable — e.g. ad hoc bank/RTGS details).
- **quotation_line_items** — `quotation_id`, `product_id` (nullable — null for custom/special-order lines), `item_no` (display order), `model`, `description`, `unit_price_incl_vat`, `quantity`.
- **proforma_invoices** — `doc_number`, `quotation_id` (nullable — null if created directly, not converted), `branch_id`, `client_id`, `care_of`, `created_by`, `invoice_date`, `validity_days`, `expiration_date` (computed on save as `invoice_date + validity_days`), `is_vat_exempt` (boolean, default false), `status`, `voided_reason`, `terms`. `care_of`/`terms` carry over unchanged from the source Quotation on conversion, same as `is_vat_exempt`.
- **proforma_line_items** — same shape as `quotation_line_items`, FK to `proforma_invoices`.
- **delivery_notes** — `doc_number` (same `HWP-{BranchID}-DN-{Sequence}-{MMYY}` scheme), `proforma_id` (nullable — optional traceability, not required), `branch_id`, `client_id`, `issued_by`, `received_by_name` (free-text/signature field for print), `issue_date`, `status`. **v1 decision: no stock-level reconciliation** — quantities recorded for audit purposes only, since stock/inventory tracking is out of scope for Phase 1.
- **delivery_note_line_items** — `delivery_note_id`, `product_id` (nullable), `description`, `quantity_issued`. No unit price — a Delivery Note is a dispatch record, not a commercial document.
- **audit_log** — `user_id`, `action` (e.g. `created`, `status_changed`, `voided`), `document_type` enum (`quotation`, `proforma_invoice`, `delivery_note`, `product`, `user`), `document_id`, `meta` (json, e.g. old/new status). This is the one deliberate exception to using real FKs instead of polymorphism — it's a log, not a data relationship.
- **document_sequences** — the numbering counter table: `branch_id`, `doc_type` (`QT`/`PF`/`DN`), `period` (`MMYY`), `last_sequence`, unique on `(branch_id, doc_type, period)`. Look up or create the row for the current branch+type+month, increment atomically, format the number. **Deliberately not `COUNT(*)` on the documents table** — that approach races when two staff create documents simultaneously; this table is the concurrency-safe source of truth for numbering.

Each document type gets its own line-item table (not a shared polymorphic one) — `quotation_line_items`, `proforma_line_items`, `delivery_note_line_items` — each with a nullable `product_id` for catalogue lines vs. free-text custom lines.

**VAT logic (must match existing staff workflow exactly):** unit prices are entered and stored VAT-inclusive (`unit_price_incl_vat`). Ex-VAT price, VAT amount, and line total are **derived at read/render time**, not stored, via `App\Support\VatCalculator` — `ex_vat = incl_vat ÷ 1.16`, `vat_amount = ex_vat × 0.16`. Storing them would let them drift if a price or the VAT rate is later corrected. **Compute at full precision throughout and round exactly once, at the point each value is returned — never round an intermediate (e.g. the unit ex-VAT price) and then multiply it.** Verified against a real historical quote (`docs/refs/QUOTE-GM18011685_CBK`): rounding the unit price first before multiplying by quantity gave a visibly wrong line total (474,137.40 vs. the real 474,137.93) — this is a real bug that was caught and fixed, not a hypothetical, and `VatCalculatorTest` pins the exact historical figures as a regression test.

**VAT exemption:** some clients (e.g. NGOs under tax withholding) get VAT-free pricing. `clients.tax_exempt` pre-fills `is_vat_exempt` on any new Quotation for that client (`QuotationForm`'s `onClientSelected`); staff can override it per document. `is_vat_exempt` carries over unchanged from the source Quotation when converting to a Pro Forma (`QuotationController::convert()`). **An exempt client is charged the ex-VAT price, not the full inclusive price with the VAT column merely zeroed for display** (PDF & Branding Amendments §4 — this reverses the original M2 implementation, confirmed wrong by the Director against a real generated quote: a 5,000.00 incl-VAT item must charge 4,310.34, not still 5,000.00). `ex_vat`/`vat_amount` are computed identically regardless of exemption; only what's charged (`line_total_incl_vat`, i.e. what the client pays) changes. No exemption certificate/reference number is captured in v1, just the boolean.

**PDF fidelity:** `resources/views/pdf/quotation.blade.php` (dompdf via `barryvdh/laravel-dompdf`) reproduces the real historical letterhead/table/footer layout — prototyped against `docs/refs/QUOTE-GM18011685_CBK` and visually confirmed at 150dpi, not guessed from the field list alone. Real brand assets (`public/images/hwp-logo-landscape.png` for the platform nav, `hwp-logo-portrait.png` and `hwp-stamp.png` for the PDF) are now in place — an earlier decision to omit the stamp ("a physical, hand-applied step — not system data") was **reversed** once a real, reusable stamp asset existed (PDF & Branding Amendments §5); that reasoning was correct at the time, not a mistake. The `IMAGE` column is still not reproduced (`Product` has no image field). The letterhead shows **both** branches' addresses on every document regardless of which branch issued it (`QuotationController::renderPdf()` passes all `Branch::orderBy('code')->get()`, not just the issuing one) — a company-wide letterhead element, not per-branch data. VAT No/PIN No/the Paybill Account label are company-wide constants in `config/company.php` (`COMPANY_VAT_NO`/`COMPANY_PIN_NO`/`COMPANY_ACCOUNT_LABEL` in `.env`) — Paybill/Account is genuinely per-branch only for the **number** (`branches.paybill`); the Account line itself is the fixed text "YOUR NAME", which is the correct M-Pesa payer convention (the payer types their own name as their reference), **not the data-entry error the PRD's problem statement originally cited** (PDF & Branding Amendments §7 — a confirmed reversal of that claim). VAT-exempt documents **visibly indicate** the exemption (a "VAT EXEMPT" label plus a terms line that changes wording), not silent zeros.

### M2: what's built

All 7 implementation-order steps from `docs/M2_Spec_HPL_Backoffice.md` §5 are done:

1. VAT-exemption migration (`clients.tax_exempt`, `quotations`/`proforma_invoices.is_vat_exempt`).
2. `App\Services\DocumentNumberService` — `HWP-{Branch}-{Type}-{Seq}-{MMYY}`, atomic via `lockForUpdate()` + a create-if-missing step that tolerates losing the race on a brand-new counter row (see the class docblock — the spec's own code sample had a real race condition; fixed during implementation).
3. `App\Http\Controllers\ClientController` (JSON search/create) + `App\Livewire\ClientPicker` (search-as-you-type, inline creation — live results double as the "did you mean X?" duplicate nudge).
4. `App\Livewire\QuotationForm` — create/edit, branch selector only for Director/IT Officer, live-computed line items via `VatCalculator`.
5. `App\Http\Controllers\QuotationController` — `send`/`accept`/`reject`/`void`, each with an independent status guard *before* `authorize()` (see the class docblock — required because `Gate::before` bypasses a policy's own FROM-status check for Director/IT Officer).
6. `resources/views/pdf/quotation.blade.php` — see PDF fidelity above.
7. `QuotationController::convert()` — creates the `ProformaInvoice` (copying line items, carrying `is_vat_exempt` unchanged) and transitions the Quotation to `converted`. Deliberately the *only* Pro Forma–touching code in this controller — no `ProformaInvoiceController`, no Pro Forma show/PDF/status routes. That's M3.

Two M1 gaps left over from M2 (auth, and the query-scoped index) have since been closed — see Authorization and the `quotations.index` route below. `resources/views/quotations/index.blade.php` is deliberately a plain table with no search/filter UI (PRD §5's fuller ambition of filtering by client/staff/date range/status) — a real gap, not silently dropped, just bigger scope than "build the index."

### Post-M2: PDF & Branding Amendments

A corrections pass after the Director reviewed a real generated quote (`HWP-CBD-QT-01-0826`) against the historical reference — two of these are confirmed **reversals** of earlier decisions, not new information layered on top:

- VAT-exemption pricing (see VAT exemption above) — reverses the original M2 behavior.
- The ink stamp is now included (see PDF fidelity above) — reverses the original "don't reproduce it" decision, correctly, now that a real asset exists.
- The "YOUR NAME" Paybill/Account text is confirmed **not** an error (see PDF fidelity above) — reverses the PRD's own problem-statement claim. `branches.account_name` is dead as a result (kept, not dropped).
- New: `care_of` and `terms` on Quotation/Pro Forma (see schema above), both editable in `QuotationForm` and carried over on conversion.
- Real brand assets in `public/images/` (landscape logo in the nav via `application-logo.blade.php`, portrait logo + stamp in the PDF).

### Mobile-first (standing principle, not a one-off)

Confirmed by the Director after reviewing the Quotation form on a phone: **every screen built from here forward — Pro Forma, Delivery Note, dashboard, catalogue, user management, M3/M4+ — must be designed mobile-first**, not designed for desktop and squeezed to fit narrow viewports afterward. This is a standing convention, on par with the UUID/policy/numbering decisions above, not scoped to the Quotation form alone.

Concretely, on every new screen:
- No horizontal scrolling and no tap targets under ~44px at a ~375-420px viewport width (`min-h-[44px]` on every interactive element — input, select, button, link).
- Grids default to a single column and widen at `sm:`/640px+ (`grid-cols-1 sm:grid-cols-2`, `grid-cols-2 sm:grid-cols-4`), not the reverse.
- Button groups stack vertically on narrow screens and go horizontal at `sm:` (`flex flex-col gap-2 sm:flex-row`, each button `w-full sm:w-auto`).
- A repeating record (e.g. a line item) that would naturally render as a wide table row is instead a **stacked card** on the editing UI — see `resources/views/livewire/quotation-form.blade.php`'s per-line-item `<div>` for the reference pattern. This is specifically about *editing* UIs; the PDF/document output stays table-based since that's reproducing a fixed historical layout, not a responsive UI (see PDF fidelity above) — `quotations/show.blade.php`'s read-only line-item `<table>` was deliberately left as-is for this reason, out of the immediate scope that prompted this principle.

### Discounts (per-line item, Form Fixes & Discounts round)

Per-line-item only — **deliberately not document-level**, so a "10% off this specific TV" and "KES 500 off that fridge" can coexist on one document, matching how staff actually negotiate prices. `discount_type` (nullable enum: `percentage`/`fixed`) and `discount_value` (nullable decimal) live on both `quotation_line_items` and `proforma_line_items` — copied verbatim on Quote→Pro Forma conversion (`QuotationController::convert()`), not recalculated.

- **Computation order is fixed and matters**: `App\Support\DiscountCalculator::applyToUnitPrice()` runs on the VAT-inclusive unit price **first**, producing an "effective price" that VAT-exemption logic then treats as if it were the original price. `App\Support\VatCalculator` itself is unmodified — it has no idea a discount happened, it just receives an already-discounted number.
- **Confirmed compounding behavior, worth remembering**: a discount and VAT-exemption on the same line compound — an exempt client pays the ex-VAT-*derived* price of the *discounted* figure, not the discounted price charged directly. E.g. 5,000 incl-VAT, 10% off → 4,500, then exempt → 4,500 ÷ 1.16 = **3,879.31** (not 4,500.00). Pinned as a regression test in `tests/Unit/Support/DiscountVatCompositionTest.php` and visually confirmed via a real rendered PDF.
- Both branches floor at zero (`max(0.0, …)`) — a fixed discount larger than the unit price, or a percentage ≥100%, charges 0 rather than going negative. The percentage floor is a deliberate defensive addition beyond the spec's literal pseudocode (which only floored the fixed branch).
- PDF display: no new table column (would break the historical layout fidelity) — the discount shows as a small note under the line's description (`.discount-note` in `resources/views/pdf/quotation.blade.php`), e.g. "10.00% off" or "-KES 500.00 off". **Use a plain ASCII hyphen, not a Unicode minus sign (−/U+2212)** — dompdf's default Helvetica has no glyph for it and silently renders `?` instead; caught via visual PDF regression check, not by any test (PHPUnit assertions on the string didn't catch a missing-glyph rendering issue).

### Save-button dirty tracking & Cancel confirmation

`QuotationForm`'s Save button is disabled until the form has actually changed, and Cancel confirms before discarding unsaved changes. This is **not** built on Livewire's native `$wire.dirty()` alone: that API only tracks changes since the *last server round-trip*, and this form has a legitimate mid-edit round-trip (selecting a client fires the nested `ClientPicker`'s event listener). Relying on `$wire.dirty()` alone would silently reset "dirty" to false the moment a client is picked, leaving Save disabled after a real edit.

Fix: a server-side `originalSnapshot` array is captured at the end of `mount()` (both create and edit paths) and compared against a live `currentSnapshot()` via a `#[Computed] isDirty()` property — this is what actually gates the Save button and feeds the Cancel confirm. Native `$wire.dirty()` is kept as a *supplementary* OR-condition in the Cancel confirm only, to catch very-recent keystrokes in a field that hasn't synced to the server yet. See the docblock on `$originalSnapshot` in `app/Livewire/QuotationForm.php` and `tests/Feature/Livewire/QuotationFormTest.php`'s `test_is_dirty_survives_the_client_selection_round_trip` for the regression coverage of exactly this failure mode.

**Save must redirect, not just dispatch a browser event with no listener** — the original M2 `save()` did `$this->dispatch('quotation-saved', …)`, which nothing in the codebase ever listened for, so clicking Save appeared to do nothing (Director-reported bug, Form Fixes & Discounts round). Diagnosed by confirming the request/response cycle was otherwise correct (Livewire wiring, CSRF, actual DB write all fine) before concluding the dispatched event was simply orphaned — fixed with `$this->redirect(route('quotations.show', $quotation), navigate: true)`. Any future Livewire form component's success path should end in a `redirect()`/`dispatch()` that something actually listens to, not an assumed-but-unwired event.

### Post-M2: Save Alert, Breadcrumbs & Brand Theming

A UI-polish pass ahead of a progress presentation to the Directors — no schema or pricing logic touched.

- **Success alert**: layout-level, not Quotation-specific — `<x-flash-messages/>` (rendered once in `layouts/app.blade.php`) reads `session('success')` and shows a dismissible, auto-timeout (5s) toast via a small Alpine `x-data`/`x-init`/`setTimeout` block, no JS library. Any future create/update action (Pro Forma, Delivery Note, catalogue management) gets the same toast for free by calling `session()->flash('success', '…')` before its redirect — nothing else to wire up. Standard Laravel flash semantics apply even through `$this->redirect(..., navigate: true)`: it's a real HTTP round-trip under the hood, so the flash set before it survives exactly like a normal redirect. Wired into `QuotationForm::save()` only, both create and edit — the controller's status-transition actions (send/accept/reject/void/convert) do **not** flash a success message; the spec's examples were scoped to "save" (create/update forms), and those five endpoints are a different action category. Trivial to extend later with the same component if wanted.
- **Breadcrumbs**: `<x-breadcrumbs :items="[['label' => ..., 'url' => ...|null], ...]" />` — a reusable component, not hand-rolled per page. The last item is always rendered as plain text (current page), regardless of whether a `url` was passed for it. Wired into all four Quotation pages (index/create/show/edit), including index, which wasn't in the spec's three named examples — a natural, low-risk extension of the same pattern to the one Quotation page that would otherwise have been the odd one out.
  - **Mobile-first applies here too**: below `sm:`/640px, the full trail (`Dashboard / Quotations / HWP-...`) collapses to a single "‹ Back to {parent}" link — the second-to-last item, i.e. the *immediate* parent, not hardcoded to always say "Quotations". On the Edit page this correctly reads "‹ Back to HWP-CBD-QT-...", not "‹ Back to Quotations", since the immediate parent of Edit is that specific document's show page.
  - No headless browser was available in this environment to verify the collapse visually in the usual way — verified instead via a real WebKitGTK-driven session (Python + PyGObject, offscreen-rendered against the actual dev server with a logged-in cookie session) at both 375px and 1280px, confirmed by inspecting the resulting screenshots rather than by trusting the CSS alone.
- **Brand theming**: `resources/css/app.css`'s `@theme` block defines `--color-brand-50`/`600`/`700`, giving `bg-brand-600`/`text-brand-600`/`border-brand-600`/etc. Tailwind v4 utility classes. `brand-600` (`#E2231A`) and `brand-50` (`#F6DCDC`) are the *exact* values `resources/views/pdf/quotation.blade.php` already uses for its banner and info-box tint respectively — reused, not re-eyeballed, so the PDF and the platform UI draw from one palette. `brand-700` is a darkened variant with no PDF equivalent (the PDF never needs a hover state).
  - Swapped: every app-specific `blue-600`/`blue-50` utility class (dashboard, quotations index/show, `QuotationForm`, `ClientPicker`) plus the nav-highlight `indigo-*` classes in `nav-link.blade.php`/`responsive-nav-link.blade.php` (the active-tab underline/left-border) — the spec explicitly named "nav highlights" as in scope even though those particular classes were indigo, not blue.
  - **Deliberately left untouched**: `welcome.blade.php` (default Laravel scaffold, not part of the authenticated app) and the Breeze auth pages' `indigo-500` focus rings/buttons (`text-input.blade.php`, `primary-button.blade.php`, `secondary-button.blade.php`) — the spec's examples ("buttons, links, nav highlights, the dashboard") describe the authenticated app's screens, not Breeze's stock scaffolding; flagging this scoping choice rather than silently expanding it.
  - Contrast: white text on `brand-600` computes to ≈4.68:1 (WCAG AA passes for normal text at ≥4.5:1) — consistent with the PDF banner, which was already visually confirmed readable.
  - Status colors are untouched by design: green (accept/success), semantic `red-*` (reject/void — a different, unthemed red from `brand-*`), amber (VAT-exempt), purple (Convert to Pro Forma) all still stand apart from the brand color.

### Post-M2: Quotations Index — Mobile Fix, Status Colors, Search & Filters

The index was built during the M1 gap-closing round, before the mobile-first standard existed — this round retrofits it and adds real search/filter usability on top.

- **Bug fixed**: the old plain 6-column `<table>` overflowed on a narrow viewport, silently pushing Status (and Date) off-screen rather than wrapping — the same class of problem the Quotation *form* had before its own mobile-first pass. Below `sm:`/640px, each quotation is now a stacked card (doc number + status badge both visible without scrolling, client/branch/creator/date as secondary lines) instead of a table row; `sm:` and up keeps the table. Same card-vs-table split pattern as `quotation-form.blade.php`'s line items.
- **Architecture change**: `QuotationController::index()` is now page-hosting only (`return view('quotations.index')`, no query) — the Policy Spec §2 query-scoping `match()`, search, and filters all moved into `App\Livewire\QuotationsIndex`, following the exact same precedent as `QuotationForm`/`create()`/`edit()`: a Livewire component needs live `wire:model` bindings for search-as-you-type and filter dropdowns without a full page reload per keystroke, and it authorizes itself in `mount()` rather than the controller checking first. `tests/Feature/Http/QuotationIndexTest.php`'s existing scoping assertions (`assertSee`/`assertDontSee` against a plain `get(route('quotations.index'))`) needed **no changes** to keep passing — a Livewire full-page component renders its complete HTML synchronously on the initial GET, same as any Blade view, so pre-existing HTTP-level tests are unaffected by moving the query into the component.
- **Status badges**: `<x-status-badge :status="..." />`, a single reusable Blade component (not hardcoded per page) — `resources/views/quotations/show.blade.php`'s status pill was also switched to it for consistency, beyond the index page the round's spec literally named. Palette is `bg-{color}-100 text-{color}-800` per status (Tailwind's standard accessible badge pairing, comfortably clearing WCAG AA without needing the kind of per-color contrast check the solid `brand-600` buttons required), deliberately drawing from bare Tailwind colors, not `brand-*` — same reasoning as the reject/void buttons: status colors must stay visually distinct from the brand color. Covers the full status vocabulary across all three doc types already documented above (including Delivery Note's `issued`, not just Quotation's set) since M3/M4 indexes are expected to reuse this same component rather than growing their own copy.
- **Search**: a single input (`wire:model.live.debounce.300ms`) matching `doc_number` OR the related client's `name` — applied as a `where(...)` *on top of* the existing role-based scoping query, never replacing it, so a Sales Staff member's search still can't surface a colleague's document even if the search term matches it (`test_search_respects_existing_scoping_for_sales_staff`).
- **Filters**: status dropdown (`where('status', ...)`) and a branch dropdown, composing with search and each other via plain chained `where()`s. The branch filter is only rendered in the view for Director/IT Officer (`is_null(auth()->user()->branch_id)`) — **and separately ignored server-side for every other role** in `QuotationsIndex::quotations()`, so hiding the `<select>` is a UX nicety, not the actual guarantee; a Branch Manager's query stays scoped to their own branch even if `branchFilter` were somehow set to another branch's ID (`test_branch_filter_has_no_effect_for_a_branch_manager`).
- Verified visually (same WebKitGTK harness as the breadcrumbs round) at 375px and 1280px, including live search/filter interaction against real seeded data across multiple statuses and both branches — not just the automated `assertSee`/`assertDontSee` coverage.
- **A build-cache gotcha worth remembering**: the new `<x-status-badge>` component's Tailwind classes (`bg-green-100`, `rounded-full`, etc.) didn't exist anywhere else in the codebase yet, so they were silently absent from `public/build/assets/app-*.css` until `npm run build` ran again — the badges visually rendered as unstyled plain text on the first local check, not because the component was broken, but because the compiled CSS was stale. Any new component introducing utility classes not already used elsewhere needs a rebuild before a "does this look right" check means anything.

### Out of scope for v1

Tax invoicing/bookkeeping, live WooCommerce sync, stock/inventory tracking, client-facing portal/login. See PRD §3 and §12 for full non-goals and phasing (Phase 2: CSV catalogue import tool; Phase 3 candidate: reporting/analytics, stock integration, in-system tax invoicing).

### Deployment (cPanel)

- Document root is Laravel's `public/` folder, not the project root — keeps `.env` and application code outside the web-accessible path.
- Dedicated MySQL database + user (cPanel MySQL Database Wizard), never shared with the WordPress/WooCommerce database.
- Deployment path depends on host SSH/Composer availability: SSH+Composer → `composer install --no-dev` + migrate over SSH; no-SSH → build `vendor/` locally and upload the full app via File Manager/FTP, migrate via a one-time protected web route.
- Production `.env` must set `APP_ENV=production`, `APP_DEBUG=false` — debug mode on a public subdomain would leak stack traces of internal business data.
- AutoSSL (Let's Encrypt) required before go-live.

## Commands

Run all commands from the project root.

- `composer run dev` — start the local dev environment (runs `php artisan dev`, which concurrently serves the app, queue listener, and Vite).
- `php artisan serve` — run just the PHP dev server.
- `npm run dev` — run just the Vite dev server (for asset changes).
- `npm run build` — build frontend assets for production.
- `composer run test` or `php artisan test` — run the full test suite (PHPUnit).
- `php artisan test --filter=TestName` — run a single test by method/class name.
- `php artisan test tests/Feature/SomeTest.php` — run a single test file.
- `./vendor/bin/pint` — run Laravel Pint (code style fixer) across the codebase.
- `./vendor/bin/pint --dirty` — run Pint only on files changed vs. git.
- `php artisan migrate` / `php artisan migrate:fresh` — run database migrations against the local MySQL database (see Architecture below).
- `php artisan tinker` — interactive REPL against the app.
- `composer run setup` — full first-time project setup (install deps, copy `.env`, generate key, migrate, build assets).

## Architecture

- **Bootstrap**: `bootstrap/app.php` uses Laravel 13's streamlined application configuration (no `app/Http/Kernel.php` or `app/Console/Kernel.php`) — middleware, exception handling, and routing are all registered here via the fluent `Application::configure()` builder.
- **Routing**: web routes in `routes/web.php`, artisan console commands in `routes/console.php`, plus an automatic health-check endpoint at `/up`.
- **Database**: MySQL locally and in production, configured via `DB_*` in `.env` (local dev database is `hpl_backoffice`, created manually — see Stack decisions above). PHPUnit tests run against an in-memory SQLite database instead (see `phpunit.xml`), independent of the dev DB.
- **Frontend**: Vite + Tailwind CSS v4 (via `@tailwindcss/vite`), assets in `resources/css` and `resources/js`, entry config in `vite.config.js`.
- **Autoloading**: PSR-4 — `App\` → `app/`, `Database\Factories\` → `database/factories/`, `Database\Seeders\` → `database/seeders/`, `Tests\` → `tests/`.
- **Factories must be updated whenever a migration adds a column**, not just the model's `$fillable`/casts. A freshly-`create()`d (not `->fresh()`'d) Eloquent instance only has the attributes its factory explicitly set — a column the factory omits reads as `null` in memory even though the DB applies its own default, which crashes on assignment to any typed property expecting that type (e.g. a Livewire component's `bool $isVatExempt = $model->is_vat_exempt`). This bit `QuotationFactory`/`ProformaInvoiceFactory`/`ClientFactory` after the VAT-exemption migration added columns without a matching factory update — fixed, but the pattern will recur with the next schema change if this step is skipped.
