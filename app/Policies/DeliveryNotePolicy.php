<?php

namespace App\Policies;

use App\Models\DeliveryNote;
use App\Models\User;

class DeliveryNotePolicy
{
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

    public function void(User $user, DeliveryNote $deliveryNote): bool
    {
        return $this->view($user, $deliveryNote);
    }
}
