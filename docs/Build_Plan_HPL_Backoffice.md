# Build Plan
## Housewife's Paradise Limited — Backoffice Quotation, Pro Forma & Delivery Note Dashboard

**Companion to:** PRD_HPL_Backoffice.md
**Stack:** PHP / Laravel

---

## 1. Stack

- **Backend/Framework:** Laravel (latest LTS-equivalent stable release at build time)
- **Frontend:** Laravel Blade + Livewire (server-rendered, reactive components without a separate SPA build/deploy step) — chosen over a React/Vite SPA because cPanel shared hosting typically has no persistent Node process; Livewire keeps everything inside the single PHP/Laravel deployment.
  - Alternative: Blade + Alpine.js for lighter interactivity, if Livewire's overhead isn't needed. Recommend starting with Livewire for the tabular/form-heavy dashboard screens (quotes, catalogue, user management) since it maps well to CRUD-heavy UI.
- **Database:** MySQL (standard on cPanel; Laravel's default, well-supported migrations/Eloquent ORM)
- **PDF generation:** `barryvdh/laravel-dompdf` (or `spatie/laravel-pdf` if Blade-to-PDF fidelity for the existing branded layout needs a headless-Chrome renderer) — chosen to replicate the current Excel-exported PDF layout (letterhead, VAT breakdown table, Paybill/Account block) as a Blade template rather than rebuilding it in a separate tool.
- **Authentication:** Laravel's built-in auth (Breeze, minimal footprint) with role-based middleware — no need for a heavier package like Jetstream given the fixed, small set of internal roles.
- **Authorization:** Laravel Policies/Gates mapped directly to the roles in PRD §4 (Director, IT Officer, Branch Manager, Sales Staff, Storekeeper).

## 2. Database Schema (table/column level)

Types shown as MySQL-appropriate; Laravel migration types map directly (`uuid`, `string`, `decimal(12,2)`, `enum`, `timestamp`, `foreignId`).

### branches
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| code | string(10), unique | `CBD`, `2RV` |
| name | string | |
| address | text | |
| phone | string | |
| paybill | string | fixes the "hardcoded YOUR NAME" error class |
| account_name | string | |
| created_at / updated_at | timestamp | |

### users
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| branch_id | FK → branches.id, nullable | null for Director/IT Officer (both-branch scope) |
| name | string | |
| email | string, unique | |
| password | string (hashed) | |
| role | enum | `director`, `it_officer`, `branch_manager`, `sales_staff`, `storekeeper` |
| active | boolean, default true | |
| created_at / updated_at | timestamp | |

### clients
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| name | string | |
| type | enum | `individual`, `corporate` |
| pin | string, nullable | KRA PIN, mainly for corporate |
| tax_exempt | boolean, default false | e.g. NGOs under tax withholding; pre-fills `is_vat_exempt` on new documents for this client |
| phone | string, nullable | |
| email | string, nullable | |
| address | text, nullable | |
| created_at / updated_at | timestamp | |

### products
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| name | string | |
| brand | string, nullable | |
| model | string, nullable | |
| category | string, nullable | |
| unit_price | decimal(12,2) | VAT-inclusive, matching current convention |
| is_service | boolean, default false | |
| active | boolean, default true | |
| source | enum | `manual`, `csv_import` |
| created_by | FK → users.id | |
| created_at / updated_at | timestamp | |

### quotations
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| doc_number | string, unique | `HWP-{branch}-QT-{seq}-{MMYY}` |
| branch_id | FK → branches.id | |
| client_id | FK → clients.id | |
| created_by | FK → users.id | |
| validity_days | integer, default 7 | |
| quote_date | date | |
| is_vat_exempt | boolean, default false | pre-filled from client's `tax_exempt`, overridable per document (§ VAT-exemption addendum) |
| status | enum | Draft, Sent, Accepted, Converted, Rejected, Expired, Voided |
| voided_reason | text, nullable | |
| created_at / updated_at | timestamp | |

### quotation_line_items
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| quotation_id | FK → quotations.id | |
| product_id | FK → products.id, nullable | null for custom/special-order lines |
| item_no | integer | display order |
| model | string, nullable | |
| description | string | |
| unit_price_incl_vat | decimal(12,2) | source of truth, matches current template |
| quantity | integer | |
| created_at / updated_at | timestamp | |

*(ex-VAT price, VAT amount, and line total are computed at read/render time from `unit_price_incl_vat`, `quantity`, and the fixed 16% VAT rate — not stored, to avoid drift if the rate or price is corrected. When the parent document's `is_vat_exempt` is true, ex-VAT price equals `unit_price_incl_vat` and VAT amount is 0 for every line.)*

### proforma_invoices
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| doc_number | string, unique | `HWP-{branch}-PF-{seq}-{MMYY}` |
| quotation_id | FK → quotations.id, nullable | null if created directly, not converted |
| branch_id | FK → branches.id | |
| client_id | FK → clients.id | |
| created_by | FK → users.id | |
| invoice_date | date | |
| validity_days | integer | |
| expiration_date | date, computed on save | `invoice_date + validity_days` |
| is_vat_exempt | boolean, default false | carried over from source Quotation on conversion, or pre-filled from client if created directly |
| status | enum | Draft, Sent, Expired, Voided, Fulfilled |
| voided_reason | text, nullable | |
| created_at / updated_at | timestamp | |

### proforma_line_items
Same shape as `quotation_line_items`, FK to `proforma_invoices.id` instead.

### delivery_notes
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| doc_number | string, unique | `HWP-{branch}-DN-{seq}-{MMYY}` |
| proforma_id | FK → proforma_invoices.id, nullable | optional traceability link (§6a) |
| branch_id | FK → branches.id | |
| client_id | FK → clients.id | |
| issued_by | FK → users.id | |
| received_by_name | string, nullable | printed signature field |
| issue_date | date | |
| status | enum | Draft, Issued, Voided |
| created_at / updated_at | timestamp | |

### delivery_note_line_items
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| delivery_note_id | FK → delivery_notes.id | |
| product_id | FK → products.id, nullable | |
| description | string | |
| quantity_issued | integer | |
| created_at / updated_at | timestamp | |

*(No unit price needed — Delivery Note is a dispatch record, not a commercial document. No stock reconciliation in Phase 1, per PRD §11.)*

### audit_log
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| user_id | FK → users.id | |
| action | string | e.g. `created`, `status_changed`, `voided` |
| document_type | enum | `quotation`, `proforma_invoice`, `delivery_note`, `product`, `user` |
| document_id | uuid | polymorphic reference (log only — not a data relationship, so this one exception to "no polymorphism" is fine) |
| meta | json, nullable | e.g. old/new status |
| created_at | timestamp | |

### document_sequences (numbering support table)
| Column | Type | Notes |
|---|---|---|
| id | uuid, PK | |
| branch_id | FK → branches.id | |
| doc_type | enum | `QT`, `PF`, `DN` |
| period | string(4) | `MMYY`, e.g. `0626` |
| last_sequence | integer | incremented atomically on each new document |
| unique(branch_id, doc_type, period) | | enforces one counter per branch+type+month |

Using a dedicated counter table (rather than `COUNT(*)` on the documents table) avoids race conditions when two staff create documents simultaneously, and makes the monthly-reset logic in PRD §10.1 trivial: look up or create the row for the current `branch_id + doc_type + period`, increment atomically, format the number.

## 3. cPanel Deployment Approach

1. **Subdomain setup:** create `backoffice.housewifesparadise.com` in cPanel, pointed at a dedicated document root (e.g. `/home/user/backoffice/public` — Laravel's `public/` folder as the web root, not the project root, to keep `.env` and application code outside the web-accessible path).
2. **Database:** create a dedicated MySQL database + user via cPanel's MySQL Database Wizard, scoped only to this application (not shared with the WordPress/WooCommerce database).
3. **Deployment method:** given typical cPanel constraints (no SSH/Composer on some shared plans), plan for two paths depending on what the host supports:
   - **If SSH + Composer available:** git pull or upload, `composer install --no-dev`, run migrations via SSH, standard Laravel deployment.
   - **If shared hosting without SSH:** build/vendor locally, upload the full application (including `vendor/`) via cPanel File Manager or FTP, run migrations through a one-time protected web route or cPanel's "Setup PHP App" / Softaculous Laravel installer if available.
4. **Environment config:** `.env` file configured with production DB credentials, `APP_ENV=production`, `APP_DEBUG=false` — critical, since debug mode on a public subdomain would leak stack traces.
5. **PDF generation dependencies:** confirm the cPanel PHP environment has the extensions dompdf/Laravel-PDF needs (usually just standard GD/mbstring, already present on most cPanel PHP builds) before committing to that package.
6. **Backups:** cPanel's built-in backup/cron tools for scheduled MySQL dumps, separate from WordPress site backups.
7. **SSL:** free AutoSSL (Let's Encrypt) via cPanel for the subdomain — must be enabled before go-live given this handles internal business data.

## 4. Milestone Plan (against PRD §12 phasing)

| Milestone | Scope | Depends on |
|---|---|---|
| M1 — Foundations | Laravel setup, auth, roles/permissions, branch/user management, database schema migrations | — |
| M2 — Quotations | Client management, quotation creation (catalogue + custom line items), numbering, PDF export | M1 |
| M3 — Pro Forma | Quote→Pro Forma conversion, pro forma PDF export, expiration logic | M2 |
| M4 — Delivery Notes | Delivery Note creation (Storekeeper + others), optional Pro Forma link, PDF export | M2 (numbering), M3 (optional link) |
| M5 — Visibility & Audit | Director/IT full dashboard (cross-branch), branch-scoped views, audit log, status tracking UI | M2–M4 |
| M6 — Catalogue | Manual product/service entry via dashboard (both IT Officer and Branch Managers) | M1 |
| M7 — Go-live | cPanel deployment, SSL, backups, UAT with actual staff, data cutover from Excel | All above |
| M8 — Phase 2 (later) | CSV import tool for catalogue, once WooCommerce backend access is available | M6 |

M1–M7 together constitute Phase 1 (MVP) as defined in the PRD, including Delivery Notes per the latest scope decision.

## 5. Open Technical Items to Confirm Before Build Starts

- Confirm the target cPanel host's PHP version and whether SSH/Composer access is available — determines the exact deployment path in §3.
- Confirm whether dompdf or a Chrome-based PDF renderer better replicates the existing branded template fidelity (worth a quick prototype of one real quote layout before committing).
