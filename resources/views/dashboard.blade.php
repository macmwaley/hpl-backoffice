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
                <div class="p-6 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    @can('create', App\Models\Quotation::class)
                        <a href="{{ route('quotations.create') }}" class="min-h-[44px] flex items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white">
                            New Quotation
                        </a>
                    @endcan
                    <a href="{{ route('quotations.index') }}" class="min-h-[44px] flex items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium">
                        View Quotations
                    </a>
                    <a href="{{ route('proforma-invoices.index') }}" class="min-h-[44px] flex items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium">
                        View Pro Formas
                    </a>
                    @can('create', App\Models\DeliveryNote::class)
                        <a href="{{ route('delivery-notes.create') }}" class="min-h-[44px] flex items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white">
                            New Delivery Note
                        </a>
                    @endcan
                    <a href="{{ route('delivery-notes.index') }}" class="min-h-[44px] flex items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium">
                        View Delivery Notes
                    </a>
                    @can('create', App\Models\Product::class)
                        <a href="{{ route('products.create') }}" class="min-h-[44px] flex items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white">
                            New Product
                        </a>
                    @endcan
                    <a href="{{ route('products.index') }}" class="min-h-[44px] flex items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium">
                        View Product Catalogue
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
