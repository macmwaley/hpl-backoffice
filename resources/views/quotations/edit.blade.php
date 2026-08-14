<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Quotations', 'url' => route('quotations.index')],
            ['label' => $quotation->doc_number, 'url' => route('quotations.show', $quotation)],
            ['label' => 'Edit', 'url' => null],
        ]" />

        <h1 class="mb-4 text-xl font-semibold">Edit Quotation</h1>
        <livewire:quotation-form :quotation="$quotation" />
    </div>
</x-app-layout>
