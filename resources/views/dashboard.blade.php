<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 space-y-1">
                    <p class="text-lg">Welcome, {{ $user->name }}.</p>
                    <p class="text-sm text-gray-600">
                        Role: <span class="font-medium capitalize">{{ str_replace('_', ' ', $user->role) }}</span>
                        &middot;
                        Scope: <span class="font-medium">{{ $branchScopeLabel }}</span>
                    </p>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 flex gap-2">
                    @can('create', App\Models\Quotation::class)
                        <a href="{{ route('quotations.create') }}" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white">
                            New Quotation
                        </a>
                    @endcan
                    <a href="{{ route('quotations.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium">
                        View Quotations
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
