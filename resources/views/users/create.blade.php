<x-app-layout>
    <div class="mx-auto max-w-lg px-4 py-8 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Users', 'url' => route('users.index')],
            ['label' => 'New User', 'url' => null],
        ]" />

        <h1 class="mb-4 text-xl font-semibold">New User</h1>

        <form method="POST" action="{{ route('users.store') }}" class="space-y-4">
            @csrf
            @include('users._form', ['assignableRoles' => $assignableRoles, 'branches' => $branches, 'targetUser' => null])

            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="min-h-[44px] w-full rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white sm:w-auto">Create user</button>
                <a href="{{ route('users.index') }}" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium sm:w-auto">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
