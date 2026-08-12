<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    // Clients aren't branch-owned (a corporate client could be served from either
    // branch), so this stays simple: any staff member with document-creation
    // rights can view/create/update clients — they're shared reference data,
    // not scoped documents.

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Client $client): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['branch_manager', 'sales_staff', 'storekeeper']);
    }

    public function update(User $user, Client $client): bool
    {
        return in_array($user->role, ['branch_manager', 'sales_staff', 'storekeeper']);
    }
}
