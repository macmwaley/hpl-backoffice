<?php

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy
{
    // Entries are written by the system on every state change (model observer /
    // service layer), never directly by a user action — so there's no
    // create/update policy here, only a read restriction.

    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['director', 'it_officer']);
        // Branch Managers do not get audit log access per the PRD — open item:
        // confirm with the client before building a branch-scoped audit view.
    }
}
