<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * User Management. Before this, the only way to create a staff account was
 * seeder/tinker — a hard blocker for HPL operating independently after
 * handoff.
 *
 * UserPolicy (already built, per the Policy Test Case Matrix's User
 * Management section) does the actual gating: Director/IT Officer manage
 * anyone via the app-wide Gate::before bypass; Branch Manager is restricted
 * to their own branch's sales_staff/storekeeper accounts. That restriction
 * is enforced twice, deliberately: once here/in the policy (the actual
 * guarantee), and once in the create/edit forms, where assignableRoles()
 * and the branch-scoped $branches list mean a Branch Manager is never even
 * shown a role or branch they couldn't assign — not just rejected after
 * picking one.
 *
 * Deactivation is never a hard delete: deactivate()/reactivate() just flip
 * the existing `active` boolean that LoginForm::authenticate() already
 * checks (see AuthenticationTest::test_deactivated_users_cannot_authenticate)
 * — no separate "is this account blocked" concept to keep in sync.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $actingUser = $request->user();

        $users = User::query()
            ->when(
                $actingUser->role === 'branch_manager',
                fn ($query) => $query->where('branch_id', $actingUser->branch_id)
            )
            ->with('branch')
            ->orderBy('name')
            ->get();

        return view('users.index', compact('users'));
    }

    public function create(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        return view('users.create', [
            'assignableRoles' => $this->assignableRoles($request->user()),
            'branches' => $this->assignableBranches($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);

        $this->authorize('create', [User::class, $validated['role']]);
        $this->ensureBranchScope($request->user(), $validated);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $validated['role'],
            'branch_id' => in_array($validated['role'], User::BRANCHLESS_ROLES, true) ? null : $validated['branch_id'],
        ]);

        return redirect()->route('users.index')->with('success', 'User account created.');
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorize('update', $user);

        return view('users.edit', [
            'targetUser' => $user,
            'assignableRoles' => $this->assignableRoles($request->user()),
            'branches' => $this->assignableBranches($request->user()),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $this->validated($request, $user);

        // Re-checked against the *new* role being assigned, same ability
        // used at create time — the update() authorize() above only
        // confirmed the target's current (pre-edit) role is editable.
        $this->authorize('create', [User::class, $validated['role']]);
        $this->ensureBranchScope($request->user(), $validated);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'branch_id' => in_array($validated['role'], User::BRANCHLESS_ROLES, true) ? null : $validated['branch_id'],
            ...(filled($validated['password'] ?? null) ? ['password' => $validated['password']] : []),
        ]);

        return redirect()->route('users.index')->with('success', 'User account updated.');
    }

    public function deactivate(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $user->update(['active' => false]);

        return back()->with('success', "{$user->name} deactivated.");
    }

    public function reactivate(User $user): RedirectResponse
    {
        $this->authorize('delete', $user); // same own-branch-staff rule as deactivation

        $user->update(['active' => true]);

        return back()->with('success', "{$user->name} reactivated.");
    }

    /**
     * @return array{name: string, email: string, password: ?string, role: string, branch_id: ?string}
     */
    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => ['required', Rule::in(User::ROLES)],
            'branch_id' => [
                Rule::requiredIf(fn () => ! in_array($request->input('role'), User::BRANCHLESS_ROLES, true)),
                'nullable',
                'exists:branches,id',
            ],
        ]);
    }

    /**
     * The dropdown not offering another branch is a UX nicety for a Branch
     * Manager (see assignableBranches()) — this is the actual guarantee,
     * re-checked server-side regardless of what the submitted form said.
     */
    private function ensureBranchScope(User $actingUser, array $validated): void
    {
        if ($actingUser->role !== 'branch_manager') {
            return;
        }

        abort_if(
            ($validated['branch_id'] ?? null) !== $actingUser->branch_id,
            403,
            'Branch Managers can only manage staff in their own branch.'
        );
    }

    /**
     * Computed via the policy itself (not a hardcoded role check) so this
     * can never drift from what create()/update() actually enforce —
     * Director/IT Officer get every role via Gate::before, Branch Manager
     * gets exactly ['sales_staff', 'storekeeper'] per UserPolicy::create().
     *
     * @return list<string>
     */
    private function assignableRoles(User $actingUser): array
    {
        return array_values(array_filter(
            User::ROLES,
            fn (string $role) => $actingUser->can('create', [User::class, $role])
        ));
    }

    /**
     * @return Collection<int, Branch>
     */
    private function assignableBranches(User $actingUser)
    {
        return Branch::query()
            ->when(
                $actingUser->role === 'branch_manager',
                fn ($query) => $query->where('id', $actingUser->branch_id)
            )
            ->orderBy('code')
            ->get();
    }
}
