{{--
    Desktop-table sort control — reusable across the Quotations/Pro Forma/
    Delivery Note indexes (same precedent as <x-status-badge>). Clicking
    toggles ascending/descending on this column, or switches to it
    (ascending first) if a different column was active. The Livewire
    component this is used inside must implement App\Livewire\Concerns\
    Sortable, since wire:click calls sortBy() by name.
--}}
@props(['field', 'label', 'sortField', 'sortDirection'])

@php
    $isActive = $sortField === $field;
@endphp

<th class="px-4 py-2">
    <button
        type="button"
        wire:click="sortBy('{{ $field }}')"
        class="inline-flex min-h-[44px] items-center gap-1 text-left font-medium text-gray-500 hover:text-gray-700"
    >
        <span>{{ $label }}</span>
        <span aria-hidden="true" class="text-[10px] leading-none {{ $isActive ? 'text-brand-600' : 'text-gray-300' }}">
            @if ($isActive && $sortDirection === 'asc')
                &#9650;
            @elseif ($isActive)
                &#9660;
            @else
                &#8645;
            @endif
        </span>
    </button>
</th>
