<div class="space-y-6">
    @if ($quotation)
        <p class="text-sm text-gray-500">Editing draft {{ $quotation->doc_number }}</p>
    @endif

    <div>
        <label class="block text-sm font-medium text-gray-700">Client</label>
        @if ($clientName)
            <div class="mt-1 flex items-center gap-2">
                <span class="font-medium">{{ $clientName }}</span>
                <button type="button" wire:click="$set('clientId', null)" class="text-sm text-blue-600">Change client</button>
            </div>
        @else
            <livewire:client-picker />
        @endif
        @error('clientId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    @if (is_null(auth()->user()->branch_id))
        <div>
            <label for="branch" class="block text-sm font-medium text-gray-700">Branch</label>
            <select id="branch" wire:model="branchId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                <option value="">Select branch…</option>
                @foreach ($this->branches as $branch)
                    <option value="{{ $branch->id }}">{{ $branch->code }} — {{ $branch->name }}</option>
                @endforeach
            </select>
            @error('branchId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
    @endif

    <div class="grid grid-cols-2 gap-4">
        <div>
            <label for="quote-date" class="block text-sm font-medium text-gray-700">Quote date</label>
            <input id="quote-date" type="date" wire:model="quoteDate" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
            @error('quoteDate') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label for="validity-days" class="block text-sm font-medium text-gray-700">Validity (days)</label>
            <input id="validity-days" type="number" min="1" wire:model="validityDays" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
            @error('validityDays') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
    </div>

    <div class="flex items-center gap-2">
        <input id="vat-exempt" type="checkbox" wire:model.live="isVatExempt">
        <label for="vat-exempt" class="text-sm text-gray-700">VAT-exempt document</label>
    </div>

    <div class="space-y-4">
        <h3 class="font-medium text-gray-900">Line items</h3>

        @foreach ($lineItems as $index => $line)
            @php $computed = $this->computedLineItems[$index]; @endphp
            <div wire:key="line-{{ $index }}" class="space-y-2 rounded-md border border-gray-200 p-3">
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        @if ($line['product_id'])
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-medium">{{ $line['description'] }}</span>
                                <button type="button" wire:click="clearProduct({{ $index }})" class="text-xs text-blue-600">Use custom entry instead</button>
                            </div>
                        @else
                            <input
                                type="text"
                                wire:model.live.debounce.300ms="lineItems.{{ $index }}.product_search"
                                placeholder="Search catalogue…"
                                class="block w-full rounded-md border-gray-300 text-sm shadow-sm"
                                autocomplete="off"
                            >
                            @if (trim($line['product_search'] ?? '') !== '')
                                <ul class="mt-1 divide-y divide-gray-100 rounded-md border border-gray-200 text-sm">
                                    @forelse ($this->productResultsFor($index) as $product)
                                        <li>
                                            <button type="button" wire:click="selectProduct({{ $index }}, '{{ $product->id }}')" class="block w-full px-2 py-1 text-left hover:bg-gray-50">
                                                {{ $product->name }} — {{ number_format($product->unit_price, 2) }}
                                            </button>
                                        </li>
                                    @empty
                                        <li class="px-2 py-1 text-gray-500">No matches — enter a custom description below.</li>
                                    @endforelse
                                </ul>
                            @endif
                            <input
                                type="text"
                                wire:model="lineItems.{{ $index }}.description"
                                placeholder="Description (custom entry)"
                                class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm"
                            >
                            @error("lineItems.{$index}.description") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                        @endif
                    </div>
                    <input
                        type="text"
                        wire:model="lineItems.{{ $index }}.model"
                        placeholder="Model (optional)"
                        class="block w-full rounded-md border-gray-300 text-sm shadow-sm"
                    >
                </div>

                <div class="grid grid-cols-4 gap-2 items-end">
                    <div>
                        <label class="block text-xs text-gray-500">Unit price (incl. VAT)</label>
                        <input type="number" step="0.01" min="0" wire:model.live="lineItems.{{ $index }}.unit_price_incl_vat" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        @error("lineItems.{$index}.unit_price_incl_vat") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500">Qty</label>
                        <input type="number" min="1" wire:model.live="lineItems.{{ $index }}.quantity" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        @error("lineItems.{$index}.quantity") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="text-sm">
                        <span class="block text-xs text-gray-500">Ex-VAT / VAT</span>
                        {{ number_format($computed['ex_vat_unit'], 2) }} / {{ number_format($computed['vat_amount_unit'], 2) }}
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium">{{ number_format($computed['line_total_incl_vat'], 2) }}</span>
                        @if (count($lineItems) > 1)
                            <button type="button" wire:click="removeLineItem({{ $index }})" class="text-sm text-red-600">Remove</button>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach

        <button type="button" wire:click="addLineItem" class="text-sm font-medium text-blue-600">+ Add line item</button>
        @error('lineItems') <span class="block text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    <div class="rounded-md border border-gray-200 p-3 text-sm">
        <div class="flex justify-between"><span>Subtotal (ex-VAT)</span><span>{{ number_format($this->totals['subtotal_excl_vat'], 2) }}</span></div>
        <div class="flex justify-between"><span>VAT</span><span>{{ number_format($this->totals['total_vat'], 2) }}</span></div>
        <div class="flex justify-between font-semibold"><span>Total</span><span>{{ number_format($this->totals['grand_total_incl_vat'], 2) }}</span></div>
        @if ($isVatExempt)
            <p class="mt-1 text-xs font-medium text-amber-600">VAT Exempt</p>
        @endif
    </div>

    <button type="button" wire:click="save" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white">
        {{ $quotation ? 'Save changes' : 'Create quotation' }}
    </button>
</div>
