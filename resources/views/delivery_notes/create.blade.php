<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Delivery Notes', 'url' => route('delivery-notes.index')],
            ['label' => 'New Delivery Note', 'url' => null],
        ]" />

        <h1 class="mb-4 text-xl font-semibold">New Delivery Note</h1>
        @if ($prefillFrom)
            <p class="mb-4 text-sm text-gray-600">Pre-filled from Pro Forma <span class="font-medium">{{ $prefillFrom->doc_number }}</span>.</p>
        @endif
        <livewire:delivery-note-form :prefill-from="$prefillFrom" />
    </div>
</x-app-layout>
