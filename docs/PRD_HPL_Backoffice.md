# Product Requirements Document
## Housewife's Paradise Limited — Backoffice Quotation & Pro Forma Dashboard

**Prepared by:** PruidWorks Studio
**Client:** Housewife's Paradise Limited (HPL)
**Domain:** backoffice.housewifesparadise.com
**Status:** Draft v1 — for client review

---

## 1. Background & Problem Statement

HPL operates two Nairobi branches — CBD and Two Rivers Mall (`2RV`) — selling major-brand appliances (Samsung, LG, and others). The company also runs a Samsung-branded storefront in partnership with Samsung Kenya.

Sales staff currently create Quotations and Pro Forma Invoices in Excel, using two separate template workbooks. Each document is a manually duplicated worksheet tab, then exported to PDF and shared with the client. This causes:

- **Manual-entry errors** — invoice numbers, dates, and line items are retyped for every document, with no validation. A review of the existing workbooks found unfilled placeholder fields (e.g. an M-Pesa account name left as "YOUR NAME") that had already gone out to a client.
- **Inconsistent numbering** — quote numbers have drifted between formats over time (e.g. `17550` → `GM18011685`) with no single authoritative sequence.
- **No visibility for management** — Directors have no way to see quotations or pro forma invoices as they're created; they must request copies from sales staff after the fact. There is no record of who created which document, for which client, or when.
- **Unsustainable file growth** — the current quotation workbook alone has 333 tabs (one per document, since 2021); the pro forma workbook has 128. This is a symptom of the underlying process, not just an inconvenience.

## 2. Goals

1. Give sales staff a fast, structured way to create Quotations and Pro Forma Invoices, replacing manual Excel entry.
2. Give Directors, the IT Officer, and Branch Managers real-time visibility into all documents created in their scope, including who created them and for which client.
3. Preserve the existing document layout, numbering conventions, VAT-inclusive pricing logic, and branch letterhead details that staff and clients are already used to.
4. Reduce manual-entry errors through structured input, computed totals, and centralized, gapless numbering.
5. Support a hybrid product catalogue: a maintained internal list of products/services for fast quoting, plus free-text custom line items for special orders.

## 3. Non-Goals (Out of Scope for v1)

- **Tax invoicing / accounting.** Pro Forma Invoice is the final document produced by this system. Formal tax invoicing, receipting, and bookkeeping remain in HPL's existing system and are not replaced or integrated here.
- **Live sync with WooCommerce.** No real-time or bidirectional integration with either WooCommerce store (housewifesparadise.com or samsungbrandstore.co.ke) in v1. Catalogue population is via manual CSV import (see §7).
- **Stock/inventory management.** Storekeeper access in v1 is limited to what's defined in §5; full stock-level tracking is a candidate for a later phase.
- **Client-facing portal.** Clients receive documents via PDF/share as today (email, WhatsApp, etc.) — no client login.

## 4. Users & Roles

| Role | Scope | Create Quote/Pro Forma | Edit/void own docs | View documents | Manage users | Manage catalogue |
|---|---|---|---|---|---|---|
| **Director** (Zul, Shenaaz) | Both branches | ✓ | ✓ (any) | All branches | ✓ | ✓ |
| **IT Officer** | Both branches | ✓ | ✓ (any) | All branches | ✓ | ✓ (primary day-to-day manager) |
| **Branch Manager** | Own branch only | ✓ | ✓ (own branch) | Own branch only | Own branch staff only | ✓ (full edit rights; used mainly as backup when IT Officer is unavailable) |
| **Sales Staff** | Own branch | ✓ | Own documents only, before conversion | Own documents only | ✗ | View/search only |
| **Storekeeper** | Own branch | ✓ (Quote/Pro Forma, same as Sales Staff) + ✓ Delivery Note/Goods Issued | Own documents only | Own branch only | ✗ | View only |

**Confirmed decisions:**
- Branch Managers see only their own branch's documents — Directors and the IT Officer are the only roles with full cross-branch visibility.
- The product catalogue is single and central (shared across both branches, not per-branch), with edit rights held by the IT Officer (primary) and both Branch Managers (backup).
- Storekeepers can create Quotations/Pro Formas and the new Delivery Note/Goods Issued document (see §6a).
- Every document records its creator, branch, and timestamp, visible to anyone with view access to it.

## 5. Core Workflow

1. **Quotation created** by sales staff (or manager/director) for an individual or corporate client — client details, line items (catalogue or custom), computed VAT and totals, auto-assigned sequential quote number.
2. **Quotation shared** — exported as PDF (matching current branded layout) directly from the dashboard, removing the manual export step.
3. **Conversion to Pro Forma Invoice** — when a client accepts, the quotation converts to a pro forma with one click, carrying over client and line-item data (no retyping), auto-assigned sequential pro forma number, and auto-calculated expiration date from a validity period (matching the current `Date + Validity days` logic).
4. **Pro Forma shared** — exported as PDF, same as today's final document; downstream tax invoicing happens in HPL's existing system, outside this dashboard.
5. **Directors/IT/Managers** can view, search, and filter all in-scope documents at any time — by branch, client, staff member, date range, or status (draft/sent/converted/expired).

## 6. Data Model (high level)

- **Users** — name, role, branch assignment, contact, active/inactive
- **Branches** — name, code (`CBD`, `2RV`), address, phone, paybill/account details (fixes the "hardcoded YOUR NAME" error class entirely — these become fixed settings, not retyped fields)
- **Clients** — name, type (individual/corporate), contact, PIN (for corporate/VAT purposes), address, VAT-exempt status (e.g. NGOs under tax withholding — see §8a)
- **Products/Services** — name, brand, model, category, unit price (VAT-inclusive, matching current convention), is_service flag, active/inactive, source (catalogue import vs. manually added)
- **Quotations** — number, branch, client, creator, date, validity period, status, line items, totals
- **Pro Forma Invoices** — number, branch, client, creator, date, expiration date (computed), source quotation (if converted), line items, totals, status
- **Line Items** — linked to a product/service OR a free-text custom entry (name, model, description, qty, unit price); VAT computed the same way as today (`unit price incl. VAT ÷ 1.16` for ex-VAT, `× 16%` for VAT amount), except for VAT-exempt clients — see §8a
- **Audit Log** — every create/edit/convert/void action, by whom, when

## 6a. Delivery Note / Goods Issued (new document type)

Added in response to Storekeeper document-creation needs. Distinct from Quote/Pro Forma — records physical dispatch of goods rather than a commercial offer.

- **Fields (proposed):** number (format `HWP-{BranchID}-DN-{Sequence}-{MMYY}`, same numbering philosophy as §10.1), branch, date, client/recipient, reference to source Pro Forma Invoice (optional — some issues may not trace back to one), line items (product/service, description, quantity issued), issued-by (storekeeper), received-by (signature/name field, for print), status (Draft/Issued/Voided).
- **Creator:** Storekeeper (also creatable by Sales Staff, Branch Manager, Director, IT Officer).
- **Relationship to other documents:** optionally linked to a Pro Forma Invoice for traceability, but not a required conversion step — HPL may issue goods against orders that didn't go through this system's Pro Forma stage.
- **Open question:** should Delivery Note quantities reconcile against stock levels? This depends on whether stock/inventory tracking (§Non-Goals, Phase 3 candidate) is pulled forward into an earlier phase — flagged for discussion, not committed in v1.

## 7. Product Catalogue Strategy

**Hybrid approach, confirmed with client:**

- Catalogue table lives in the new database — this is the system of record for fast quoting.
- **Seeding:** manual CSV import from WooCommerce once backend/export access is available (not required for v1 launch — the system works with an empty or partially-seeded catalogue from day one).
- **Ongoing maintenance:** products/services can be added directly via the dashboard (name, brand, category, price, is_service flag) by authorized roles — same fields the CSV import will populate, so both paths feed the same table.
- **Custom line items:** every quote/pro forma line supports a manual entry for special orders or anything not yet catalogued, exactly as staff do today, but now captured as structured data rather than free-form spreadsheet text.
- **CSV import tool** (once backend access is available) should be a repeatable admin feature (upload → column mapping → preview → confirm), not a one-time script — so it can be re-run or reused for the Samsung store catalogue later if desired.

## 8. Document Fidelity Requirements

- PDF output must preserve the existing branded layout (letterhead, terms of sale, validity statement, Paybill/Account block, Prepared By / Date fields) that clients already recognize.
- VAT-inclusive pricing entry stays as the source of truth, with ex-VAT price and VAT amount computed automatically — matching current staff workflow, not changing how they think about pricing.
- Numbering: single, centralized, sequential numbering scheme replacing the inconsistent historical formats. **Format:** `HWP-{BranchID}-{DocType}-{Sequence}-{MMYY}` — see §10.1 for full spec.

## 8a. VAT-Exempt Clients

Some clients — notably NGOs operating under tax withholding — receive VAT-free pricing. This is tracked as a boolean on the Client record (`tax_exempt`), which pre-fills the same flag on any Quotation or Pro Forma created for that client; staff can override it per document if needed. When active, line items skip the VAT split entirely (full price treated as ex-VAT, VAT amount zero), and the PDF output visibly indicates the document is VAT-exempt rather than silently showing zeros. No exemption certificate/reference number is captured in v1 — just the exempt/not-exempt status.

## 9. Technical Approach

- Hosted on **backoffice.housewifesparadise.com**, deployed via cPanel, with its own dedicated database — separate from the WordPress/WooCommerce site.
- Stack and framework choice to be confirmed based on PruidWorks' standard delivery stack and cPanel hosting constraints.
- Role-based access control enforced at the application layer, matching the permissions matrix in §4.

## 10. Confirmed Decisions (Directors)

1. **Numbering:** `HWP-{BranchID}-{DocType}-{Sequence}-{MMYY}`, e.g. `HWP-2RV-QT-01-0626` = 1st Quotation at the Two Rivers Mall branch in June 2026. Sequence resets monthly, per branch and per document type. Branch codes: `CBD` and `2RV` (Two Rivers Mall). Doc type codes: `QT` (Quotation), `PF` (Pro Forma), `DN` (Delivery Note).
2. **Product catalogue:** single, central catalogue (not per-branch). Both Branch Managers have full edit rights on it. In practice, the IT Officer normally manages it day-to-day; managers step in only when the IT Officer is unavailable (rare, but the permission must be there).
3. **Storekeeper role:** broader than originally assumed —
   - Full Quotation/Pro Forma creation rights, same as Sales Staff.
   - **New document type: Delivery Note / Goods Issued** — records items physically leaving the branch against a completed order, with storekeeper as creator. This is a new object in the data model, not a variant of Quote/Pro Forma (see §6a below).
4. **Document statuses:** approved — see table below.

   | Status | Applies to | Meaning |
   |---|---|---|
   | Draft | Quote, Pro Forma | Created, not yet shared with client |
   | Sent | Quote, Pro Forma | Shared with client (PDF exported/delivered) |
   | Accepted | Quote | Client confirmed intent to proceed (precedes conversion) |
   | Converted | Quote | Converted into a Pro Forma Invoice |
   | Rejected | Quote | Client declined |
   | Expired | Quote, Pro Forma | Past validity/expiration date without action |
   | Voided | Quote, Pro Forma | Cancelled after creation, with reason logged |
   | Fulfilled | Pro Forma | Order completed/handed to client's external invoicing process |

   Every status change is timestamped and attributed to the user who made it, feeding the audit trail described in §6.

## 11. Status

All open questions have been resolved and confirmed by the Directors. One design decision remains for the build phase (not blocking, but worth deciding before Delivery Note UI is built): whether Delivery Note quantities should reconcile against stock levels, per the note in §6a. Since stock/inventory tracking is not otherwise in scope for Phase 1, the simplest default is to launch Delivery Notes **without** stock reconciliation (quantities recorded for audit purposes only) and revisit if HPL wants stock-level tracking in a later phase.

## 12. Suggested Phasing

- **Phase 1 (MVP):** User/role management, client management, quotation creation with custom line items, PDF export, pro forma conversion, Delivery Note / Goods Issued document type (§6a), Director/IT full visibility dashboard, branch-scoped Manager/Sales/Storekeeper views, centralized numbering, central product catalogue (manual entry).
- **Phase 2:** CSV import tool for the catalogue once WooCommerce backend access is available.
- **Phase 3 (candidate, not committed):** Reporting/analytics (e.g. quote-to-conversion rates per branch/staff), stock-level integration tied to Delivery Notes, tax invoice stage if HPL later wants it in-system.

---

*This document reflects full alignment with the Directors as of this draft. All open questions have been resolved; see §11 for the one remaining build-phase design default to confirm.*
