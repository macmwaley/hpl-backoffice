@props(['items'])

{{--
    Save Alert, Breadcrumbs & Brand Theming round, §2. $items is an ordered
    list of ['label' => ..., 'url' => ...|null] — the last item is always
    the current page (rendered as plain text, never a link) regardless of
    whether it has a url.

    Mobile-first (CLAUDE.md standing principle): a full multi-segment trail
    doesn't fit a ~375-420px viewport, so narrow screens collapse to a
    single "‹ Back to {parent}" link (the second-to-last item — the
    immediate parent, not always "Quotations") instead of the desktop trail.
--}}
@php
    $items = collect($items)->values();
    $backTarget = $items->count() >= 2 ? $items[$items->count() - 2] : null;
@endphp

<nav aria-label="Breadcrumb" class="mb-4">
    <div class="flex sm:hidden">
        @if ($backTarget && ($backTarget['url'] ?? null))
            <a
                href="{{ $backTarget['url'] }}"
                wire:navigate
                class="flex min-h-[44px] items-center gap-1 text-sm font-medium text-gray-600"
            >
                <span aria-hidden="true">&lsaquo;</span> Back to {{ $backTarget['label'] }}
            </a>
        @endif
    </div>

    <ol class="hidden flex-wrap items-center gap-1 text-sm text-gray-500 sm:flex">
        @foreach ($items as $item)
            <li class="flex items-center gap-1">
                @unless ($loop->first)
                    <span aria-hidden="true">/</span>
                @endunless

                @if (($item['url'] ?? null) && ! $loop->last)
                    <a href="{{ $item['url'] }}" wire:navigate class="hover:text-gray-700 hover:underline">{{ $item['label'] }}</a>
                @else
                    <span class="font-medium text-gray-900" aria-current="page">{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
