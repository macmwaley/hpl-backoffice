<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Delivery Notes', 'url' => route('delivery-notes.index')],
            ['label' => 'New Delivery Note', 'url' => null],
        ]" />

        <h1 class="mb-4 text-xl font-semibold">New Delivery Note</h1>
        <livewire:delivery-note-form />
    </div>
</x-app-layout>
