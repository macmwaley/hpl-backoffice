<div class="space-y-6">
    @if ($quotation)
        <p class="text-sm text-gray-500">Editing draft {{ $quotation->doc_number }}</p>
    @endif

    <div>
        <label class="block text-sm font-medium text-gray-700">Client</label>
        @if ($clientName)
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <span class="font-medium">{{ $clientName }}</span>
                <a href="{{ route('clients.edit', $clientId) }}" class="min-h-[44px] px-2 py-3 text-sm text-brand-600">Edit client</a>
                <button type="button" wire:click="$set('clientId', null)" class="min-h-[44px] px-2 text-sm text-brand-600">Change client</button>
            </div>
        @else
            <livewire:client-picker />
        @endif
        @error('clientId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    <div>
        <label for="care-of" class="block text-sm font-medium text-gray-700">C/O (contact person, optional)</label>
        <input id="care-of" type="text" wire:model.live.debounce.300ms="careOf" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
        @error('careOf') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    @if (is_null(auth()->user()->branch_id))
        <div>
            <label for="branch" class="block text-sm font-medium text-gray-700">Branch</label>
            <select id="branch" wire:model.live="branchId" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
                <option value="">Select branch…</option>
                @foreach ($this->branches as $branch)
                    <option value="{{ $branch->id }}">{{ $branch->code }} — {{ $branch->name }}</option>
                @endforeach
            </select>
            @error('branchId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label for="quote-date" class="block text-sm font-medium text-gray-700">Quote date</label>
            <input id="quote-date" type="date" wire:model.live="quoteDate" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
            @error('quoteDate') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
        <div>
            <label for="validity-days" class="block text-sm font-medium text-gray-700">Validity (days)</label>
            <input id="validity-days" type="number" min="1" wire:model.live="validityDays" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
            @error('validityDays') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>
    </div>

    <div class="flex items-center gap-2">
        <input id="vat-exempt" type="checkbox" wire:model.live="isVatExempt" class="h-5 w-5">
        <label for="vat-exempt" class="text-sm text-gray-700">VAT-exempt document</label>
    </div>

    {{--
        Mobile-first standard (CLAUDE.md): each line item is a stacked
        "card", not a horizontal table row — the historical PDF layout is a
        table, but this is the *editing* UI, not the document, and most
        staff use this on a phone. Internal grids are 1-2 columns on a
        narrow screen and widen at sm:/640px+, so nothing needs horizontal
        scrolling or gets squeezed unreadably small at ~375-420px.
    --}}
    <div class="space-y-4">
        <h3 class="font-medium text-gray-900">Line items</h3>

        @foreach ($lineItems as $index => $line)
            @php $computed = $this->computedLineItems[$index]; @endphp
            <div wire:key="line-{{ $index }}" class="space-y-3 rounded-md border border-gray-200 p-3">
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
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
                                                {{ $product->name }} — {{ number_format($product->unit_price, 2) }}
                                            </button>
                                        </li>
                                    @empty
                                        <li class="px-2 py-2 text-gray-500">No matches — enter a custom description below.</li>
                                    @endforelse
                                </ul>
                            @endif
                            <input
                                type="text"
                                wire:model.live.debounce.300ms="lineItems.{{ $index }}.description"
                                placeholder="Description (custom entry)"
                                class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm"
                            >
                            @error("lineItems.{$index}.description") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                        @endif
                    </div>
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="lineItems.{{ $index }}.model"
                        placeholder="Model (optional)"
                        class="block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm"
                    >
                </div>

                <div class="rounded-md bg-gray-50 p-3">
                    <label for="line-image-{{ $index }}" class="block text-xs font-medium text-gray-600">Product image (optional)</label>
                    <input
                        id="line-image-{{ $index }}"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        wire:model="lineImages.{{ $index }}"
                        class="mt-2 block w-full text-sm"
                    >
                    @error("lineImages.{$index}") <span class="text-xs text-red-600">{{ $message }}</span> @enderror

                    @if (! empty($lineImages[$index]))
                        <img src="{{ $lineImages[$index]->temporaryUrl() }}" class="mt-2 h-20 w-20 rounded object-contain" alt="Selected product image preview">
                    @elseif (! empty($line['image_path']))
                        <img src="{{ asset('storage/'.$line['image_path']) }}" class="mt-2 h-20 w-20 rounded object-contain" alt="Current product image">
                    @endif

                    @if (! empty($lineImages[$index]) || ! empty($line['image_path']))
                        <button type="button" wire:click="removeLineImage({{ $index }})" class="mt-1 min-h-[44px] text-xs text-red-600">Remove image</button>
                    @endif
                </div>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:items-end">
                    <div>
                        <label class="block text-xs text-gray-500">Unit price (incl. VAT)</label>
                        <input type="number" step="0.01" min="0" wire:model.live="lineItems.{{ $index }}.unit_price_incl_vat" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm">
                        @error("lineItems.{$index}.unit_price_incl_vat") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500">Qty</label>
                        <input type="number" min="1" wire:model.live="lineItems.{{ $index }}.quantity" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm">
                        @error("lineItems.{$index}.quantity") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    </div>
                    <div class="text-sm">
                        <span class="block text-xs text-gray-500">Ex-VAT / VAT</span>
                        {{ number_format($computed['ex_vat_unit'], 2) }} / {{ number_format($computed['vat_amount_unit'], 2) }}
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium">{{ number_format($computed['line_total_incl_vat'], 2) }}</span>
                        @if (count($lineItems) > 1)
                            <button type="button" wire:click="removeLineItem({{ $index }})" class="min-h-[44px] px-2 text-sm text-red-600">Remove</button>
                        @endif
                    </div>
                </div>

                {{-- Form Fixes & Discounts §3: per-line only, optional, value input only shown once a type is picked. --}}
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs text-gray-500">Discount</label>
                        <select wire:model.live="lineItems.{{ $index }}.discount_type" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm">
                            <option value="">No discount</option>
                            <option value="percentage">Percentage off</option>
                            <option value="fixed">Fixed amount off (KES)</option>
                        </select>
                    </div>
                    @if (($line['discount_type'] ?? '') !== '')
                        <div>
                            <label class="block text-xs text-gray-500">
                                {{ $line['discount_type'] === 'percentage' ? 'Percent off' : 'KES off' }}
                            </label>
                            <input type="number" step="0.01" min="0" wire:model.live="lineItems.{{ $index }}.discount_value" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 text-sm shadow-sm">
                            @error("lineItems.{$index}.discount_value") <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                            <p class="mt-1 text-xs text-gray-500">
                                Effective price: {{ number_format($computed['effective_unit_price_incl_vat'], 2) }} (was {{ number_format($line['unit_price_incl_vat'], 2) }})
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach

        <button type="button" wire:click="addLineItem" class="min-h-[44px] px-2 text-sm font-medium text-brand-600">+ Add line item</button>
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

    <div>
        <label for="terms" class="block text-sm font-medium text-gray-700">Terms</label>
        <textarea id="terms" wire:model.live.debounce.300ms="terms" rows="4" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm"></textarea>
        <p class="mt-1 text-xs text-gray-500">Pre-filled — edit freely (e.g. to add bank transfer/RTGS details for this client).</p>
        @error('terms') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>

    <div class="flex flex-col gap-2 sm:flex-row">
        <button
            type="button"
            wire:click="save"
            @disabled(! $this->isDirty)
            class="min-h-[44px] w-full rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"
        >
            {{ $quotation ? 'Save changes' : 'Create quotation' }}
        </button>

        {{--
            Confirm check combines the server-tracked isDirty (survives
            round-trips like picking a client — see $originalSnapshot's
            docblock) with Livewire's native $wire.dirty() (catches very
            recent keystrokes in a deferred field that haven't synced yet).
            Either signal being true means there's something to lose.
        --}}
        <a
            href="{{ $quotation ? route('quotations.show', $quotation) : route('quotations.index') }}"
            wire:navigate
            x-data
            x-on:click="if (({{ $this->isDirty ? 'true' : 'false' }} || $wire.dirty()) && ! confirm('You have unsaved changes — are you sure you want to leave?')) { $event.preventDefault(); }"
            class="flex min-h-[44px] w-full items-center justify-center rounded-md border border-gray-300 px-4 py-2 text-sm font-medium sm:w-auto"
        >
            Cancel
        </a>
    </div>
</div>
