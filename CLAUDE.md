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

- **branches** — code (`CBD`/`2RV`, unique), name, address, phone, `paybill`, `account_name`. Fixed settings records, not retyped per document — this specifically fixes a real error class from the old workbooks (a hardcoded "YOUR NAME" placeholder that shipped to a client).
- **users** — `branch_id` (nullable — null means Director/IT Officer, both-branch scope), name, email, password, `role` enum (`director`, `it_officer`, `branch_manager`, `sales_staff`, `storekeeper`), `active`.
- **clients** — name, `type` enum (`individual`/`corporate`), `pin` (KRA PIN, corporate), phone, email, address, **`tax_exempt`** (boolean, default false — spec'd, not yet migrated, see VAT exemption note below).
- **products** — name, brand, model, category, `unit_price` (VAT-inclusive), `is_service`, `active`, `source` enum (`manual`/`csv_import`), `created_by`. Single shared table, not scoped per branch.
- **quotations** — `doc_number` (unique), `branch_id`, `client_id`, `created_by`, `validity_days` (default 7), `quote_date`, **`is_vat_exempt`** (boolean, default false, spec'd not yet migrated), `status` enum, `voided_reason` (nullable).
- **quotation_line_items** — `quotation_id`, `product_id` (nullable — null for custom/special-order lines), `item_no` (display order), `model`, `description`, `unit_price_incl_vat`, `quantity`.
- **proforma_invoices** — `doc_number`, `quotation_id` (nullable — null if created directly, not converted), `branch_id`, `client_id`, `created_by`, `invoice_date`, `validity_days`, `expiration_date` (computed on save as `invoice_date + validity_days`), **`is_vat_exempt`** (boolean, default false, spec'd not yet migrated), `status`, `voided_reason`.
- **proforma_line_items** — same shape as `quotation_line_items`, FK to `proforma_invoices`.
- **delivery_notes** — `doc_number` (same `HWP-{BranchID}-DN-{Sequence}-{MMYY}` scheme), `proforma_id` (nullable — optional traceability, not required), `branch_id`, `client_id`, `issued_by`, `received_by_name` (free-text/signature field for print), `issue_date`, `status`. **v1 decision: no stock-level reconciliation** — quantities recorded for audit purposes only, since stock/inventory tracking is out of scope for Phase 1.
- **delivery_note_line_items** — `delivery_note_id`, `product_id` (nullable), `description`, `quantity_issued`. No unit price — a Delivery Note is a dispatch record, not a commercial document.
- **audit_log** — `user_id`, `action` (e.g. `created`, `status_changed`, `voided`), `document_type` enum (`quotation`, `proforma_invoice`, `delivery_note`, `product`, `user`), `document_id`, `meta` (json, e.g. old/new status). This is the one deliberate exception to using real FKs instead of polymorphism — it's a log, not a data relationship.
- **document_sequences** — the numbering counter table: `branch_id`, `doc_type` (`QT`/`PF`/`DN`), `period` (`MMYY`), `last_sequence`, unique on `(branch_id, doc_type, period)`. Look up or create the row for the current branch+type+month, increment atomically, format the number. **Deliberately not `COUNT(*)` on the documents table** — that approach races when two staff create documents simultaneously; this table is the concurrency-safe source of truth for numbering.

Each document type gets its own line-item table (not a shared polymorphic one) — `quotation_line_items`, `proforma_line_items`, `delivery_note_line_items` — each with a nullable `product_id` for catalogue lines vs. free-text custom lines.

**VAT logic (must match existing staff workflow exactly):** unit prices are entered and stored VAT-inclusive (`unit_price_incl_vat`). Ex-VAT price, VAT amount, and line total are **derived at read/render time**, not stored, via `App\Support\VatCalculator` — `ex_vat = incl_vat ÷ 1.16`, `vat_amount = ex_vat × 0.16`. Storing them would let them drift if a price or the VAT rate is later corrected. **Compute at full precision throughout and round exactly once, at the point each value is returned — never round an intermediate (e.g. the unit ex-VAT price) and then multiply it.** Verified against a real historical quote (`docs/refs/QUOTE-GM18011685_CBK`): rounding the unit price first before multiplying by quantity gave a visibly wrong line total (474,137.40 vs. the real 474,137.93) — this is a real bug that was caught and fixed, not a hypothetical, and `VatCalculatorTest` pins the exact historical figures as a regression test.

**VAT exemption:** some clients (e.g. NGOs under tax withholding) get VAT-free pricing. `clients.tax_exempt` pre-fills `is_vat_exempt` on any new Quotation for that client (`QuotationForm`'s `onClientSelected`); staff can override it per document. `is_vat_exempt` carries over unchanged from the source Quotation when converting to a Pro Forma (`QuotationController::convert()`). When `is_vat_exempt` is true, `VatCalculator` skips the split per line: `ex_vat = incl_vat`, `vat_amount = 0` — the exemption is document-level, not line-level. No exemption certificate/reference number is captured in v1, just the boolean.

**PDF fidelity:** `resources/views/pdf/quotation.blade.php` (dompdf via `barryvdh/laravel-dompdf`) reproduces the real historical letterhead/table/footer layout — prototyped against `docs/refs/QUOTE-GM18011685_CBK` and visually confirmed at 150dpi, not guessed from the field list alone. Two things from the reference are deliberately not reproduced: the ink stamp (a physical, hand-applied step — not system data) and the `IMAGE` column (`Product` has no image field in the schema). VAT No/PIN No are company-wide constants in `config/company.php` (`COMPANY_VAT_NO`/`COMPANY_PIN_NO` in `.env`), not a DB column — unlike Paybill/Account, which is genuinely per-branch (`branches.paybill`/`account_name`) and is what actually fixes the "YOUR NAME" bug from the PRD. VAT-exempt documents **visibly indicate** the exemption (a "VAT EXEMPT" label plus a terms line that changes wording), not silent zeros.

### M2: what's built

All 7 implementation-order steps from `docs/M2_Spec_HPL_Backoffice.md` §5 are done:

1. VAT-exemption migration (`clients.tax_exempt`, `quotations`/`proforma_invoices.is_vat_exempt`).
2. `App\Services\DocumentNumberService` — `HWP-{Branch}-{Type}-{Seq}-{MMYY}`, atomic via `lockForUpdate()` + a create-if-missing step that tolerates losing the race on a brand-new counter row (see the class docblock — the spec's own code sample had a real race condition; fixed during implementation).
3. `App\Http\Controllers\ClientController` (JSON search/create) + `App\Livewire\ClientPicker` (search-as-you-type, inline creation — live results double as the "did you mean X?" duplicate nudge).
4. `App\Livewire\QuotationForm` — create/edit, branch selector only for Director/IT Officer, live-computed line items via `VatCalculator`.
5. `App\Http\Controllers\QuotationController` — `send`/`accept`/`reject`/`void`, each with an independent status guard *before* `authorize()` (see the class docblock — required because `Gate::before` bypasses a policy's own FROM-status check for Director/IT Officer).
6. `resources/views/pdf/quotation.blade.php` — see PDF fidelity above.
7. `QuotationController::convert()` — creates the `ProformaInvoice` (copying line items, carrying `is_vat_exempt` unchanged) and transitions the Quotation to `converted`. Deliberately the *only* Pro Forma–touching code in this controller — no `ProformaInvoiceController`, no Pro Forma show/PDF/status routes. That's M3.

**Not built, and out of scope for M2 specifically (not just deferred without reason):** any `GET /quotations` index/listing (query-scoping by role, per Policy Spec §2) and Breeze/login (M1). Both are real gaps for actually using this as a working app, not oversights — flagged, not silently skipped.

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
