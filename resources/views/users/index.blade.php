<x-app-layout>
    <div class="mx-auto max-w-4xl px-4 py-8 space-y-4 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Users', 'url' => null],
        ]" />

        <div class="flex items-center justify-between">
            <h1 class="text-xl font-semibold">Users</h1>
            <a href="{{ route('users.create') }}" class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white">New User</a>
        </div>

        {{--
            Mobile-first standard: stacked cards below sm:, same pattern as
            quotations-index's card list — name/status both visible without
            scrolling.
        --}}
        <div class="space-y-3 sm:hidden">
            @forelse ($users as $target)
                <div class="rounded-md border border-gray-200 bg-white p-3 shadow-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium">{{ $target->name }}</span>
                        <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $target->active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                            {{ $target->active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                    <dl class="mt-2 space-y-1 text-sm text-gray-600">
                        <div class="flex justify-between gap-2"><dt>Email</dt><dd class="text-right">{{ $target->email }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Role</dt><dd>{{ ucwords(str_replace('_', ' ', $target->role)) }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Branch</dt><dd>{{ $target->branch?->code ?? 'All branches' }}</dd></div>
                    </dl>
                    <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                        @can('update', $target)
                            <a href="{{ route('users.edit', $target) }}" class="flex min-h-[44px] items-center justify-center rounded-md border border-gray-300 px-3 text-sm font-medium">Edit</a>
                        @endcan
                        @can('delete', $target)
                            <form method="POST" action="{{ route($target->active ? 'users.deactivate' : 'users.reactivate', $target) }}" class="w-full">
                                @csrf
                                <button type="submit" class="min-h-[44px] w-full rounded-md border px-3 text-sm font-medium {{ $target->active ? 'border-red-300 text-red-700' : 'border-green-300 text-green-700' }}">
                                    {{ $target->active ? 'Deactivate' : 'Reactivate' }}
                                </button>
                            </form>
                        @endcan
                    </div>
                </div>
            @empty
                <p class="rounded-md border border-gray-200 bg-white p-4 text-center text-sm text-gray-500">No users in scope yet.</p>
            @endforelse
        </div>

        {{-- sm:/640px and up: table. --}}
        <div class="hidden overflow-hidden bg-white shadow-sm sm:block sm:rounded-lg">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-500">
                    <tr>
                        <th class="px-4 py-2">Name</th>
                        <th class="px-4 py-2">Email</th>
                        <th class="px-4 py-2">Role</th>
                        <th class="px-4 py-2">Branch</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($users as $target)
                        <tr>
                            <td class="px-4 py-2">{{ $target->name }}</td>
                            <td class="px-4 py-2">{{ $target->email }}</td>
                            <td class="px-4 py-2">{{ ucwords(str_replace('_', ' ', $target->role)) }}</td>
                            <td class="px-4 py-2">{{ $target->branch?->code ?? 'All branches' }}</td>
                            <td class="px-4 py-2">
                                <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $target->active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                                    {{ $target->active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                <div class="flex flex-wrap items-center gap-3">
                                    @can('update', $target)
                                        <a href="{{ route('users.edit', $target) }}" class="text-brand-600 hover:underline">Edit</a>
                                    @endcan
                                    @can('delete', $target)
                                        <form method="POST" action="{{ route($target->active ? 'users.deactivate' : 'users.reactivate', $target) }}">
                                            @csrf
                                            <button type="submit" class="{{ $target->active ? 'text-red-700' : 'text-green-700' }} hover:underline">
                                                {{ $target->active ? 'Deactivate' : 'Reactivate' }}
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-6 text-center text-gray-500">No users in scope yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
