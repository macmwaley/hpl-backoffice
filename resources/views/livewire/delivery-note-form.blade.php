<div class="space-y-6">
    <div>
        <label class="block text-sm font-medium text-gray-700">Client</label>
        @if ($clientName)
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <span class="font-medium">{{ $clientName }}</span>
                <button type="button" wire:click="$set('clientId', null)" class="min-h-[44px] px-2 text-sm text-brand-600">Change client</button>
            </div>
        @else
            <livewire:client-picker />
        @endif
        @error('clientId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    @if (is_null(auth()->user()->branch_id))
        <div>
            <label for="branch" class="block text-sm font-medium text-gray-700">Branch</label>
            <select id="branch" wire:model="branchId" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
                <option value="">Select branch…</option>
                @foreach ($this->branches as $branch)
                    <option value="{{ $branch->id }}">{{ $branch->code }} — {{ $branch->name }}</option>
                @endforeach
            </select>
            @error('branchId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
    @endif

    {{-- Genuinely optional — not every delivery traces back to a Pro Forma. --}}
    <div>
        <label class="block text-sm font-medium text-gray-700">Source Pro Forma (optional)</label>
        @if ($proformaInvoiceLabel)
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <span class="font-medium">{{ $proformaInvoiceLabel }}</span>
                <button type="button" wire:click="clearProforma" class="min-h-[44px] px-2 text-sm text-brand-600">Clear</button>
            </div>
        @else
            <input
                type="text"
                wire:model.live.debounce.300ms="proformaSearch"
                placeholder="Search Pro Forma by number…"
                class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm"
                autocomplete="off"
            >
            @if (trim($proformaSearch) !== '')
                <ul class="mt-1 divide-y divide-gray-100 rounded-md border border-gray-200 text-sm">
                    @forelse ($this->proformaResults as $proformaInvoice)
                        <li>
                            <button type="button" wire:click="selectProforma('{{ $proformaInvoice->id }}')" class="block min-h-[44px] w-full px-3 py-2 text-left hover:bg-gray-50">
                                {{ $proformaInvoice->doc_number }}
                            </button>
                        </li>
                    @empty
                        <li class="px-3 py-2 text-gray-500">No matching Pro Forma — leave blank if this delivery doesn't trace back to one.</li>
                    @endforelse
                </ul>
            @endif
        @endif
        @error('proformaInvoiceId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="issue-date" class="block text-sm font-medium text-gray-700">Issue date</label>
            <input id="issue-date" type="date" wire:model="issueDate" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
            @error('issueDate') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label for="received-by-name" class="block text-sm font-medium text-gray-700">Received by (optional)</label>
            <input id="received-by-name" type="text" wire:model="receivedByName" placeholder="Recipient's name, for print/signature" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
            @error('receivedByName') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
    </div>

    {{--
        Mobile-first standard (CLAUDE.md): stacked cards, same pattern as
        quotation-form.blade.php's line items — trimmed to product +
        quantity only, no pricing/VAT fields (this is a dispatch record,
        not a commercial document).
    --}}
    <div class="space-y-4">
        <h3 class="font-medium text-gray-900">Items</h3>

        @foreach ($lineItems as $index => $line)
            <div wire:key="line-{{ $index }}" class="space-y-3 rounded-md border border-gray-200 p-3">
                <div>
                    @if ($line['product_id'])
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium">{{ $line['description'] }}</span>
                            <button type="button" wire:click="clearProduct({{ $index }})" class="min-h-[44px] px-2 text-xs text-brand-600">Use custom entry instead</button>
                        </div>
                    @else
                        <input
                            type="text"
                            wire:model.live.debounce.300ms="lineItems.{{ $index }}.product_search"
                            placeholder="Search catalogue…"
                            class="block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm"
                            autocomplete="off"
                        >
                        @if (trim($line['product_search'] ?? '') !== '')
                            <ul class="mt-1 divide-y divide-gray-100 rounded-md border border-gray-200 text-sm">
                                @forelse ($this->productResultsFor($index) as $product)
                                    <li>
                                        <button type="button" wire:click="selectProduct({{ $index }}, '{{ $product->id }}')" class="block min-h-[44px] w-full px-2 py-2 text-left hover:bg-gray-50">
                                            {{ $product->name }}
                                        </button>
                                    </li>
                                @empty
                                    <li class="px-2 py-2 text-gray-500">No matches — enter a custom description below.</li>
                                @endforelse
                            </ul>
                        @endif
                        <input
                            type="text"
                            wire:model="lineItems.{{ $index }}.description"
                            placeholder="Description (custom entry)"
                            class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm"
                        >
                        @error("lineItems.{$index}.description") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    @endif
                </div>

                <div class="flex items-end justify-between gap-3">
                    <div class="w-32">
                        <label class="block text-xs text-gray-500">Qty issued</label>
                        <input type="number" min="1" wire:model="lineItems.{{ $index }}.quantity_issued" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm">
                        @error("lineItems.{$index}.quantity_issued") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    </div>
                    @if (count($lineItems) > 1)
                        <button type="button" wire:click="removeLineItem({{ $index }})" class="min-h-[44px] px-2 text-sm text-red-600">Remove</button>
                    @endif
                </div>
            </div>
        @endforeach

        <button type="button" wire:click="addLineItem" class="min-h-[44px] px-2 text-sm font-medium text-brand-600">+ Add item</button>
        @error('lineItems') <span class="block text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    <div class="flex flex-col gap-2 sm:flex-row">
        <button
            type="button"
            wire:click="save"
            class="min-h-[44px] w-full rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white sm:w-auto"
        >
            Create Delivery Note
        </button>

        <a
            href="{{ route('delivery-notes.index') }}"
            wire:navigate
            class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium sm:w-auto"
        >
            Cancel
        </a>
    </div>
</div>
