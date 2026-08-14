<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'branch_id', 'role', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /**
     * Single source of truth for the role enum — shared by UserController
     * (assignableRoles(), validation) and users/create|edit.blade.php's role
     * dropdown, so the list can't drift from the users table's enum column.
     *
     * @var list<string>
     */
    public const ROLES = ['director', 'it_officer', 'branch_manager', 'sales_staff', 'storekeeper'];

    /**
     * Roles that carry both-branch scope — branch_id is null for these,
     * required for every other role. Shared by UserController's validation
     * and the create/edit forms' branch field.
     *
     * @var list<string>
     */
    public const BRANCHLESS_ROLES = ['director', 'it_officer'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
