<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'branch_manager'; // scoped by branch_id in the query
    }

    public function view(User $user, User $target): bool
    {
        return $user->role === 'branch_manager'
            && $user->branch_id === $target->branch_id;
    }

    public function create(User $user, string $targetRole): bool
    {
        return $user->role === 'branch_manager'
            && in_array($targetRole, ['sales_staff', 'storekeeper']);
    }

    public function update(User $user, User $target): bool
    {
        return $user->role === 'branch_manager'
            && $user->branch_id === $target->branch_id
            && in_array($target->role, ['sales_staff', 'storekeeper']);
    }

    public function delete(User $user, User $target): bool
    {
        return $this->update($user, $target); // deactivation uses the same own-branch-staff rule
    }
}
