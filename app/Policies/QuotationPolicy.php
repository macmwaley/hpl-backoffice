<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;

class QuotationPolicy
{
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

    public function void(User $user, Quotation $quotation): bool
    {
        return $this->view($user, $quotation); // same visibility rule; voided_reason is required at the request-validation layer, not here
    }
}
