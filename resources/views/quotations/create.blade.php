<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Quotations', 'url' => route('quotations.index')],
            ['label' => 'New Quotation', 'url' => null],
        ]" />

        <h1 class="mb-4 text-xl font-semibold">New Quotation</h1>
        <livewire:quotation-form />
    </div>
</x-app-layout>
