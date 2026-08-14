<x-app-layout>
    <div class="mx-auto max-w-lg px-4 py-8 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Product Catalogue', 'url' => route('products.index')],
            ['label' => 'New Product', 'url' => null],
        ]" />

        <h1 class="mb-4 text-xl font-semibold">New Product</h1>

        <form method="POST" action="{{ route('products.store') }}" class="space-y-4">
            @csrf
            @include('products._form', ['product' => null])

            <div class="flex flex-col gap-2 sm:flex-row">
                <button type="submit" class="min-h-[44px] w-full rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white sm:w-auto">Add product</button>
                <a href="{{ route('products.index') }}" class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium sm:w-auto">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
