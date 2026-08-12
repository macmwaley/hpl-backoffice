<?php

namespace App\Policies;

use App\Models\DeliveryNote;
use App\Models\User;

class DeliveryNotePolicy
{
    /**
     * The only terminal status a Delivery Note has — 'draft' and 'issued'
     * are both non-terminal. Only DocumentReopenService's reason-required,
     * distinctly-audited override can touch a voided one.
     */
    private const TERMINAL_STATUSES = ['voided'];

    public function viewAny(User $user): bool
    {
        return true; // all roles can list; scoping happens in the query, not here
    }

    public function view(User $user, DeliveryNote $deliveryNote): bool
    {
        return match ($user->role) {
            'branch_manager' => $user->branch_id === $deliveryNote->branch_id,
            // Storekeepers get the same rights as Sales Staff here — both can
            // create/view/update their own, per the confirmed Storekeeper scope.
            'sales_staff', 'storekeeper' => $user->id === $deliveryNote->issued_by,
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['branch_manager', 'sales_staff', 'storekeeper']);
    }

    public function update(User $user, DeliveryNote $deliveryNote): bool
    {
        if ($deliveryNote->status !== 'draft') {
            return false;
        }

        return match ($user->role) {
            'branch_manager' => $user->branch_id === $deliveryNote->branch_id,
            'sales_staff', 'storekeeper' => $user->id === $deliveryNote->issued_by,
            default => false,
        };
    }

    /**
     * "any non-terminal status → voided", matching QuotationPolicy::void().
     * NOTE for whoever builds the Delivery Note controller (M4): this alone
     * isn't sufficient — Gate::before bypasses this check entirely for
     * Director/IT Officer, since it never even calls this method for them.
     * The controller needs its own independent status guard ahead of
     * authorize(), same as QuotationController::ensureNotTerminal(), or a
     * Director could silently re-void an already-voided delivery note
     * through this endpoint.
     */
    public function void(User $user, DeliveryNote $deliveryNote): bool
    {
        return ! in_array($deliveryNote->status, self::TERMINAL_STATUSES, true) && $this->view($user, $deliveryNote);
    }

    /**
     * Editing a voided delivery note (a terminal status) is a Director/IT
     * Officer-only override, via Gate::before — no branch/creator exception
     * for restricted roles, unlike view/update/void above. Always false
     * here deliberately; see DocumentReopenService for the reason-required,
     * distinctly-audited flow that actually performs the edit.
     */
    public function reopen(User $user, DeliveryNote $deliveryNote): bool
    {
        return false;
    }
}
