{{--
    Shared by create.blade.php and edit.blade.php. $targetUser is null on
    create — old()'s second argument falls back to the existing value on
    edit and to '' otherwise, so this one partial covers both.

    $assignableRoles/$branches are computed server-side in UserController
    (assignableRoles()/assignableBranches()) via the same UserPolicy checks
    that actually gate the request — a Branch Manager never sees a role or
    branch here they couldn't assign, not just a rejection after picking one.
--}}
<div>
    <label for="name" class="block text-sm font-medium text-gray-700">Name</label>
    <input id="name" name="name" type="text" value="{{ old('name', $targetUser?->name) }}" required class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
    @error('name') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>

<div>
    <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
    <input id="email" name="email" type="email" value="{{ old('email', $targetUser?->email) }}" required class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
    @error('email') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>

<div>
    <label for="password" class="block text-sm font-medium text-gray-700">
        Password @if ($targetUser) <span class="font-normal text-gray-500">(leave blank to keep current)</span> @endif
    </label>
    <input id="password" name="password" type="password" @if (! $targetUser) required @endif minlength="8" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
    <p class="mt-1 text-xs text-gray-500">Set directly by an admin — there's no email verification or reset flow yet.</p>
    @error('password') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>

<div>
    <label for="role" class="block text-sm font-medium text-gray-700">Role</label>
    <select id="role" name="role" required class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
        @foreach ($assignableRoles as $role)
            <option value="{{ $role }}" @selected(old('role', $targetUser?->role) === $role)>{{ ucwords(str_replace('_', ' ', $role)) }}</option>
        @endforeach
    </select>
    @error('role') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>

<div>
    <label for="branch_id" class="block text-sm font-medium text-gray-700">Branch</label>
    <select id="branch_id" name="branch_id" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
        @if (array_intersect(App\Models\User::BRANCHLESS_ROLES, $assignableRoles))
            <option value="">— Not applicable (Director / IT Officer) —</option>
        @endif
        @foreach ($branches as $branch)
            <option value="{{ $branch->id }}" @selected(old('branch_id', $targetUser?->branch_id) === $branch->id)>{{ $branch->code }} — {{ $branch->name }}</option>
        @endforeach
    </select>
    <p class="mt-1 text-xs text-gray-500">Required for every role except Director / IT Officer.</p>
    @error('branch_id') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>
