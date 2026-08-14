{{--
    Mobile-card-layout counterpart to <x-sortable-header> — there are no
    table headers to click below sm:, so this offers the same field ×
    direction combinations as one plain <select>. The Livewire component
    this is used inside must implement App\Livewire\Concerns\Sortable,
    since wire:change calls sortByOption() by name with the option's
    "field:direction" value.
--}}
@props(['options', 'current'])

<select
    wire:change="sortByOption($event.target.value)"
    class="block min-h-[44px] w-full rounded-md border-gray-300 text-sm shadow-sm sm:hidden"
    aria-label="Sort by"
>
    @foreach ($options as $value => $label)
        <option value="{{ $value }}" @selected($value === $current)>{{ $label }}</option>
    @endforeach
</select>
