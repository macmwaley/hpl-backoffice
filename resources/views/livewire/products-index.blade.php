<div class="space-y-4">
    @can('create', App\Models\Product::class)
        <a
            href="{{ route('products.create') }}"
            wire:navigate
            class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white"
        >
            New Product
        </a>
    @endcan

    <input
        type="text"
        wire:model.live.debounce.300ms="search"
        placeholder="Search by name, brand, or model…"
        class="block min-h-[44px] w-full rounded-md border-gray-300 text-sm shadow-sm sm:max-w-xs"
    >

    {{-- Mobile-first standard: stacked cards below sm:, same pattern as every other index in this app. --}}
    <div class="space-y-3 sm:hidden">
        @forelse ($products as $product)
            <div class="rounded-md border border-gray-200 bg-white p-3 shadow-sm">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-medium">{{ $product->name }}</span>
                    <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $product->active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                        {{ $product->active ? 'Active' : 'Inactive' }}
                    </span>
                </div>
                <dl class="mt-2 space-y-1 text-sm text-gray-600">
                    <div class="flex justify-between gap-2"><dt>Brand / Model</dt><dd class="text-right">{{ $product->brand ?? '—' }} {{ $product->model ? "/ {$product->model}" : '' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Category</dt><dd>{{ $product->category ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Type</dt><dd>{{ $product->is_service ? 'Service' : 'Product' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Unit price</dt><dd>{{ number_format($product->unit_price, 2) }}</dd></div>
                </dl>
                <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                    @can('update', $product)
                        <a href="{{ route('products.edit', $product) }}" wire:navigate class="flex min-h-[44px] items-center justify-center rounded-md border border-gray-300 px-3 text-sm font-medium">Edit</a>
                    @endcan
                    @can('delete', $product)
                        <form method="POST" action="{{ route($product->active ? 'products.deactivate' : 'products.reactivate', $product) }}" class="w-full">
                            @csrf
                            <button type="submit" class="min-h-[44px] w-full rounded-md border px-3 text-sm font-medium {{ $product->active ? 'border-red-300 text-red-700' : 'border-green-300 text-green-700' }}">
                                {{ $product->active ? 'Deactivate' : 'Reactivate' }}
                            </button>
                        </form>
                    @endcan
                </div>
            </div>
        @empty
            <p class="rounded-md border border-gray-200 bg-white p-4 text-center text-sm text-gray-500">No products match.</p>
        @endforelse
    </div>

    {{-- sm:/640px and up: table. --}}
    <div class="hidden overflow-hidden bg-white shadow-sm sm:block sm:rounded-lg">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-2">Name</th>
                    <th class="px-4 py-2">Brand</th>
                    <th class="px-4 py-2">Model</th>
                    <th class="px-4 py-2">Category</th>
                    <th class="px-4 py-2">Type</th>
                    <th class="px-4 py-2">Unit price</th>
                    <th class="px-4 py-2">Status</th>
                    <th class="px-4 py-2">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($products as $product)
                    <tr>
                        <td class="px-4 py-2">{{ $product->name }}</td>
                        <td class="px-4 py-2">{{ $product->brand ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $product->model ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $product->category ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $product->is_service ? 'Service' : 'Product' }}</td>
                        <td class="px-4 py-2">{{ number_format($product->unit_price, 2) }}</td>
                        <td class="px-4 py-2">
                            <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $product->active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                                {{ $product->active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex flex-wrap items-center gap-3">
                                @can('update', $product)
                                    <a href="{{ route('products.edit', $product) }}" wire:navigate class="text-brand-600 hover:underline">Edit</a>
                                @endcan
                                @can('delete', $product)
                                    <form method="POST" action="{{ route($product->active ? 'products.deactivate' : 'products.reactivate', $product) }}">
                                        @csrf
                                        <button type="submit" class="{{ $product->active ? 'text-red-700' : 'text-green-700' }} hover:underline">
                                            {{ $product->active ? 'Deactivate' : 'Reactivate' }}
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-6 text-center text-gray-500">No products match.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $products->links() }}
</div>
