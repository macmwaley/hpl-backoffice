<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Product $product): bool
    {
        return true;
    }

    // The catalogue is single and central (not branch-scoped), so there is no
    // branch check here — any Branch Manager can edit any product, matching the
    // confirmed decision. Director/IT Officer already pass via Gate::before.

    public function create(User $user): bool
    {
        return $user->role === 'branch_manager';
    }

    public function update(User $user, Product $product): bool
    {
        return $user->role === 'branch_manager';
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->role === 'branch_manager';
    }
}
