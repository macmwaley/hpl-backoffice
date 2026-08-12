<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

class QuotationPolicy
{
    /**
     * Statuses a Quotation can never leave via the normal send/accept/
     * reject/void endpoints — only DocumentReopenService's reason-required,
     * distinctly-audited override can touch a document in one of these.
     */
    private const TERMINAL_STATUSES = ['rejected', 'expired', 'voided', 'converted'];

    public function viewAny(User $user): bool
    {
        return true; // all roles can list; scoping happens in the query, not here
    }

    public function view(User $user, Quotation $quotation): bool
    {
        return match ($user->role) {
            'branch_manager' => $user->branch_id === $quotation->branch_id,
            'sales_staff', 'storekeeper' => $user->id === $quotation->created_by,
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['branch_manager', 'sales_staff', 'storekeeper']);
    }

    public function update(User $user, Quotation $quotation): bool
    {
        if ($quotation->status !== 'draft') {
            return false;
        }

        return match ($user->role) {
            'branch_manager' => $user->branch_id === $quotation->branch_id,
            'sales_staff', 'storekeeper' => $user->id === $quotation->created_by,
            default => false,
        };
    }

    /**
     * "send" is defined as draft → sent, which is exactly what update()
     * already requires — no need to duplicate the status check.
     */
    public function send(User $user, Quotation $quotation): bool
    {
        return $this->update($user, $quotation);
    }

    /**
     * accept/reject apply to 'sent' quotations, not 'draft' — reusing
     * update() here would be the same class of bug convert() had fixed
     * against it: update() hard-requires 'draft', so a 'sent' quotation
     * would be permanently unreachable for every restricted role if this
     * used update() instead of view() + an explicit status check.
     */
    public function accept(User $user, Quotation $quotation): bool
    {
        return $quotation->status === 'sent' && $this->view($user, $quotation);
    }

    public function reject(User $user, Quotation $quotation): bool
    {
        return $quotation->status === 'sent' && $this->view($user, $quotation);
    }

    /**
     * "any non-terminal status → voided" per the spec — the previous version
     * of this method had no status guard at all, which would have let an
     * already-voided or already-converted quotation be "voided" again.
     */
    public function void(User $user, Quotation $quotation): bool
    {
        return ! in_array($quotation->status, self::TERMINAL_STATUSES, true) && $this->view($user, $quotation);
    }

    /**
     * Editing a voided quotation (a terminal status) is a Director/IT
     * Officer-only override, via Gate::before — no branch/creator exception
     * for restricted roles, unlike view/update/void above. Always false
     * here deliberately; see DocumentReopenService for the reason-required,
     * distinctly-audited flow that actually performs the edit.
     */
    public function reopen(User $user, Quotation $quotation): bool
    {
        return false;
    }
}
