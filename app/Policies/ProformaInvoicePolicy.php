<?php

namespace App\Policies;

use App\Models\ProformaInvoice;
use App\Models\Quotation;
use App\Models\User;

class ProformaInvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return true; // all roles can list; scoping happens in the query, not here
    }

    public function view(User $user, ProformaInvoice $proformaInvoice): bool
    {
        return match ($user->role) {
            'branch_manager' => $user->branch_id === $proformaInvoice->branch_id,
            'sales_staff', 'storekeeper' => $user->id === $proformaInvoice->created_by,
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['branch_manager', 'sales_staff', 'storekeeper']);
    }

    public function update(User $user, ProformaInvoice $proformaInvoice): bool
    {
        // Never editable once fulfilled, expired, or voided — only draft/sent are live.
        if (! in_array($proformaInvoice->status, ['draft', 'sent'])) {
            return false;
        }

        return match ($user->role) {
            'branch_manager' => $user->branch_id === $proformaInvoice->branch_id,
            'sales_staff', 'storekeeper' => $user->id === $proformaInvoice->created_by,
            default => false,
        };
    }

    /**
     * draft → sent, matching QuotationPolicy::accept()/reject()'s pattern:
     * an explicit FROM-status check plus view(), not a reuse of update()
     * (which allows both 'draft' and 'sent' for editability — broader than
     * what "may this be sent right now" actually means).
     */
    public function send(User $user, ProformaInvoice $proformaInvoice): bool
    {
        return $proformaInvoice->status === 'draft' && $this->view($user, $proformaInvoice);
    }

    /**
     * sent → fulfilled. Same explicit-FROM-status pattern as send() above.
     */
    public function fulfilled(User $user, ProformaInvoice $proformaInvoice): bool
    {
        return $proformaInvoice->status === 'sent' && $this->view($user, $proformaInvoice);
    }

    /**
     * "any non-terminal status → voided", matching QuotationPolicy::void().
     * This alone isn't sufficient on its own — Gate::before bypasses this
     * check entirely for Director/IT Officer, since it never even calls
     * this method for them. ProformaInvoiceController's ensureNotTerminal()
     * (and ensureStatus() for send()/fulfilled() above) is the independent
     * guard that closes that gap, same as QuotationController's.
     */
    public function void(User $user, ProformaInvoice $proformaInvoice): bool
    {
        return ! in_array($proformaInvoice->status, ProformaInvoice::TERMINAL_STATUSES, true) && $this->view($user, $proformaInvoice);
    }

    /**
     * Conversion is gated on the source Quotation (the Pro Forma doesn't exist yet),
     * not on this policy's own view/update rules.
     *
     * Uses QuotationPolicy::view() (branch/creator ownership) rather than
     * update() deliberately: update() requires status === 'draft', which can
     * never be true at the same time as the 'accepted' status this method
     * requires — chaining them together would make conversion permanently
     * unreachable for every non-bypassing role.
     */
    public function convert(User $user, Quotation $quotation): bool
    {
        return app(QuotationPolicy::class)->view($user, $quotation)
            && $quotation->status === 'accepted';
    }

    /**
     * Editing a fulfilled or voided Pro Forma (terminal statuses) is a
     * Director/IT Officer-only override, via Gate::before — no branch/creator
     * exception for restricted roles, unlike view/update/void above. Always
     * false here deliberately; see DocumentReopenService for the
     * reason-required, distinctly-audited flow that actually performs the edit.
     */
    public function reopen(User $user, ProformaInvoice $proformaInvoice): bool
    {
        return false;
    }
}
