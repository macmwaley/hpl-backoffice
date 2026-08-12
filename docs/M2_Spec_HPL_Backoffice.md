# M2 Spec: Client Management & Quotation Creation Flow
## Housewife's Paradise Backoffice

Companion to PRD_HPL_Backoffice.md, Build_Plan_HPL_Backoffice.md, and Policy_Spec_HPL_Backoffice.md. Covers the first user-facing milestone — everything needed for a salesperson to create and share a quotation, matching the current Excel workflow's fields exactly (per the historical templates reviewed).

---

## 1. Client Management

### Fields (from ClientPolicy + PRD §6)
- `name` (required)
- `type`: `individual` | `corporate` (required)
- `pin` (optional — KRA PIN; recommend prompting for it when `type = corporate`, since the historical quotes show corporate clients almost always supply one, individuals rarely do)
- `phone`, `email`, `address` (all optional — historical data shows these are inconsistently filled, don't make them required and block quote creation on missing contact info)
- `tax_exempt` (boolean, default false) — for VAT-exempt clients (e.g. NGOs operating under tax withholding). Pre-fills `is_vat_exempt` on new documents for this client, but staff can override per-document. **No certificate/reference number captured for now** — just the exempt/not-exempt flag, per client decision.

### Behavior
- **Search-as-you-type** on client name when starting a new quote — the historical workbook shows the same clients (e.g. repeat corporate accounts) recur across dozens of quotes; avoid creating duplicate client records for the same company under slightly different name spellings. Add a "did you mean X?" suggestion rather than a hard duplicate block, since staff should still be able to proceed if it's genuinely a new contact at a known company.
- **Inline creation**: creating a quote should allow adding a new client without leaving the quote form (modal or expandable section), matching how sales staff currently work — they don't manage clients separately from the act of quoting.
- No client-level branch scoping (per Policy Spec §7) — any branch can quote to any client.

---

## 2. Document Numbering Service

Implements the `document_sequences` table logic. This is the one piece of shared infrastructure both Quotation and Pro Forma creation depend on — build it first, as its own service class, not inline in a controller.

```php
class DocumentNumberService
{
    public function next(Branch $branch, string $docType): string
    {
        $period = now()->format('my'); // MMYY, e.g. 0626

        return DB::transaction(function () use ($branch, $docType, $period) {
            $sequence = DocumentSequence::lockForUpdate()->firstOrCreate(
                ['branch_id' => $branch->id, 'doc_type' => $docType, 'period' => $period],
                ['last_sequence' => 0]
            );
            $sequence->increment('last_sequence');

            return sprintf('HWP-%s-%s-%02d-%s', $branch->code, $docType, $sequence->last_sequence, $period);
        });
    }
}
```

`lockForUpdate()` inside the transaction is what prevents two staff creating documents at the same moment from getting the same number — this is the concurrency protection flagged in the build plan. Call this once, at the moment a document is actually persisted (not on form load — a user opening the create form and abandoning it shouldn't burn a sequence number).

---

## 3. Quotation Creation Flow

### Fields (matching the historical template exactly — PRD §8 fidelity requirement)
- Client (select existing or create inline)
- Quote date (defaults to today)
- Validity days (defaults to 7, matching current convention)
- `is_vat_exempt` (boolean, pre-filled from the client's `tax_exempt` flag, staff-overridable per document — see §1a below)
- Line items, each with:
  - Product (autocomplete against catalogue) **or** custom entry (model/description typed manually)
  - Unit price, VAT-inclusive (source of truth — pre-filled from catalogue if a product was selected, editable either way)
  - Quantity
  - Ex-VAT price, VAT amount, line total — **computed and displayed live, never stored** (per Build Plan §2 note)
- Running total, computed live as line items change

### §1a. VAT-Exempt Pricing Logic
When `is_vat_exempt = true` on a Quotation or Pro Forma:
- Ex-VAT price = the full `unit_price_incl_vat` value (no VAT split applied)
- VAT amount = 0 for every line
- The PDF template should visibly indicate the document is VAT-exempt (e.g. a small "VAT Exempt" label near the totals), rather than just silently showing a zero VAT column — this matters for audit clarity given the compliance context.
- This flag carries over automatically when a Quotation converts to a Pro Forma (same computation logic applies on the Pro Forma side).
- Schema addition needed: `is_vat_exempt` (boolean, default false) on both `quotations` and `proforma_invoices`, plus `tax_exempt` (boolean, default false) on `clients` — add as a new migration rather than editing the already-committed table migrations, since those have already been run locally.

### Status flow (from Policy Spec §2)
`draft` → `sent` → `accepted` → `converted` (to Pro Forma)
`draft`/`sent` → `rejected` or `expired` (terminal, no reopen path per current scope)
any non-terminal status → `voided` (with reason; reopenable by Director/IT per the DocumentReopenService)

- **`draft → sent`**: triggered by the PDF export/share action, not a separate manual toggle — matches how staff actually work (they don't think of "marking as sent", they think of "sending it").
- **`sent → accepted`**: manual action, since only the client's real-world response tells the system this — no automatic trigger.
- **`accepted → converted`**: the "Convert to Pro Forma" button, gated by `QuotationPolicy::convert` (Policy Spec §3).

### PDF Export
- Blade template replicating the historical layout exactly: letterhead (branch address/phone/VAT/PIN), `TO:`/`C/O`/client details, quote number + date, line item table (ITEM/MODEL/DESCRIPTION/UNIT PRICE –VAT/AMOUNT –VAT/VAT/UNIT PRICE INCL. VAT/QTY/AMOUNT), TOTAL row, terms/validity sentence, Paybill/Account (pulled from `branches` table, not retyped), Prepared By (auto-filled from the logged-in user, not left blank).
- **Do this as an early prototype** (per Build Plan §5 open item) before building the rest of the quote flow — confirms dompdf can hit this fidelity bar before more is built on top of the assumption that it can.

---

## 4. Suggested Routes

```
GET    /clients                    — search/list (all roles with document-creation rights)
POST   /clients                    — create (inline from quote form or standalone)

GET    /quotations                 — index, scoped per Policy Spec §2 query-scoping rules
POST   /quotations                 — create (draft)
GET    /quotations/{id}            — view
PUT    /quotations/{id}            — update (draft only)
POST   /quotations/{id}/send       — transitions draft→sent, triggers PDF generation
POST   /quotations/{id}/accept     — transitions sent→accepted
POST   /quotations/{id}/reject     — transitions sent→rejected
POST   /quotations/{id}/void       — transitions any non-terminal→voided, requires reason
POST   /quotations/{id}/convert    — creates a ProformaInvoice, transitions quotation→converted
GET    /quotations/{id}/pdf        — download/preview
```

Each write route should call the corresponding Policy method before proceeding — this is where the 47-case test matrix gets exercised against real HTTP behavior (cases #44–47 specifically).

---

## 5. Implementation Order for Claude Code

1. New migration adding `tax_exempt` to `clients` and `is_vat_exempt` to `quotations`/`proforma_invoices` (§1a) — small and independent, do this first since everything else touches these tables.
2. `DocumentNumberService` + its own focused test (numbering, monthly reset, concurrent-creation safety).
3. `ClientController` + inline-creation UI piece.
4. Quotation create/edit form with live-computed line item totals, including the VAT-exempt toggle and its effect on computed values (this is the most UI-heavy piece — likely a Livewire component given the build plan's stack choice).
5. Quotation status-transition endpoints, wired to `QuotationPolicy`.
6. PDF Blade template — prototype against one real historical quote first (e.g. recreate `QUOTE-GM18011685_CBK` from the original workbook and compare output side-by-side), then confirm the VAT-exempt variant renders clearly too.
7. Wire the "Convert to Pro Forma" action once Quotation is solid, confirming `is_vat_exempt` carries over correctly — this is the seam into M3, so stop here for M2 and hand off cleanly rather than blurring into Pro Forma work.
