{{--
    Layout-level, not Quotation-specific — every future create/update action
    (Pro Forma, Delivery Note, client creation, catalogue management) flashes
    'success' to the session and gets this same toast for free (Save Alert
    round). session()->flash() survives a full-page redirect (including
    Livewire's redirect(navigate: true), which is a real HTTP round-trip
    under the hood) without any extra wiring.
--}}
@if (session('success'))
    <div
        x-data="{ show: true }"
        x-init="setTimeout(() => show = false, 5000)"
        x-show="show"
        x-transition
        class="fixed inset-x-0 top-4 z-50 flex justify-center px-4"
    >
        <div class="flex w-full max-w-sm items-start gap-3 rounded-md bg-green-600 px-4 py-3 text-sm font-medium text-white shadow-lg sm:max-w-md">
            <span class="flex-1">{{ session('success') }}</span>
            <button
                type="button"
                x-on:click="show = false"
                class="flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center text-white/80 hover:text-white"
                aria-label="Dismiss"
            >
                &times;
            </button>
        </div>
    </div>
@endif
