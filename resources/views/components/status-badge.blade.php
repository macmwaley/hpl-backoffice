@props(['status'])

{{--
    Quotations Index round §3: a single mapping, not hardcoded per page —
    Pro Forma and Delivery Note indexes (M3/M4) reuse this same component
    rather than each growing their own copy. Deliberately a separate palette
    from `brand-*` (per the branding round: status colors must stay
    distinct from the brand color) — bare Tailwind `red-*`/`green-*`/etc.,
    same reasoning already applied to the reject/void buttons on the
    Quotation show page. `bg-*-100 text-*-800` is Tailwind's standard
    accessible badge pairing (light background, dark text) across every
    color in the palette, comfortably clearing WCAG AA without needing a
    per-color contrast check the way the brand-600 buttons did.
--}}
@php
    $palette = [
        'draft' => 'bg-gray-100 text-gray-800',
        'sent' => 'bg-blue-100 text-blue-800',
        'accepted' => 'bg-green-100 text-green-800',
        'converted' => 'bg-purple-100 text-purple-800',
        'rejected' => 'bg-red-100 text-red-800',
        'expired' => 'bg-amber-100 text-amber-800',
        'voided' => 'bg-red-100 text-red-800',
        'fulfilled' => 'bg-teal-100 text-teal-800',
        'issued' => 'bg-blue-100 text-blue-800',
    ];
    $classes = $palette[$status] ?? 'bg-gray-100 text-gray-800';
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium capitalize {$classes}"]) }}>
    {{ str_replace('_', ' ', $status) }}
</span>
