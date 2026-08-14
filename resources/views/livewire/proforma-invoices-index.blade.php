<div class="space-y-4">
    {{--
        No "New Pro Forma" button here — unlike Quotations, a Pro Forma is
        only ever created via QuotationController::convert(), never
        directly, so there's nothing to link to.
    --}}
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="Search by client or number…"
            class="block min-h-[44px] w-full rounded-md border-gray-300 text-sm shadow-sm sm:max-w-xs"
        >

        <select wire:model.live="statusFilter" class="block min-h-[44px] w-full rounded-md border-gray-300 text-sm shadow-sm sm:w-auto">
            <option value="">All statuses</option>
            @foreach (['draft', 'sent', 'fulfilled', 'expired', 'voided'] as $status)
                <option value="{{ $status }}">{{ ucfirst($status) }}</option>
            @endforeach
        </select>

        @if (is_null(auth()->user()->branch_id))
            <select wire:model.live="branchFilter" class="block min-h-[44px] w-full rounded-md border-gray-300 text-sm shadow-sm sm:w-auto">
                <option value="">All branches</option>
                @foreach ($this->branches as $branch)
                    <option value="{{ $branch->id }}">{{ $branch->code }} — {{ $branch->name }}</option>
                @endforeach
            </select>
        @endif

        <x-sort-select :options="$this->sortOptions()" :current="$sortField.':'.$sortDirection" />
    </div>

    {{-- Mobile-first standard: stacked cards below sm:, same pattern as quotations-index. --}}
    <div class="space-y-3 sm:hidden">
        @forelse ($proformaInvoices as $proformaInvoice)
            <a
                href="{{ route('proforma-invoices.show', $proformaInvoice) }}"
                wire:navigate
                class="block min-h-[44px] rounded-md border border-gray-200 bg-white p-3 shadow-sm"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="font-medium text-brand-600">{{ $proformaInvoice->doc_number }}</span>
                    <x-status-badge :status="$proformaInvoice->status" />
                </div>
                <dl class="mt-2 space-y-1 text-sm text-gray-600">
                    <div class="flex justify-between gap-2"><dt>Client</dt><dd class="text-right">{{ $proformaInvoice->client->name }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Branch</dt><dd>{{ $proformaInvoice->branch->code }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Created by</dt><dd class="text-right">{{ $proformaInvoice->creator->name }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Date</dt><dd>{{ $proformaInvoice->invoice_date->toDateString() }}</dd></div>
                </dl>
            </a>
        @empty
            <p class="rounded-md border border-gray-200 bg-white p-4 text-center text-sm text-gray-500">No Pro Forma Invoices in scope yet.</p>
        @endforelse
    </div>

    {{-- sm:/640px and up: table, unchanged structurally from quotations-index. --}}
    <div class="hidden overflow-hidden bg-white shadow-sm sm:block sm:rounded-lg">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <x-sortable-header field="doc_number" label="Number" :sort-field="$sortField" :sort-direction="$sortDirection" />
                    <x-sortable-header field="client" label="Client" :sort-field="$sortField" :sort-direction="$sortDirection" />
                    <th class="px-4 py-2">Branch</th>
                    <th class="px-4 py-2">Created by</th>
                    <x-sortable-header field="invoice_date" label="Date" :sort-field="$sortField" :sort-direction="$sortDirection" />
                    <x-sortable-header field="status" label="Status" :sort-field="$sortField" :sort-direction="$sortDirection" />
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($proformaInvoices as $proformaInvoice)
                    <tr>
                        <td class="px-4 py-2">
                            <a href="{{ route('proforma-invoices.show', $proformaInvoice) }}" wire:navigate class="font-medium text-brand-600">
                                {{ $proformaInvoice->doc_number }}
                            </a>
                        </td>
                        <td class="px-4 py-2">{{ $proformaInvoice->client->name }}</td>
                        <td class="px-4 py-2">{{ $proformaInvoice->branch->code }}</td>
                        <td class="px-4 py-2">{{ $proformaInvoice->creator->name }}</td>
                        <td class="px-4 py-2">{{ $proformaInvoice->invoice_date->toDateString() }}</td>
                        <td class="px-4 py-2"><x-status-badge :status="$proformaInvoice->status" /></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-gray-500">No Pro Forma Invoices in scope yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $proformaInvoices->links() }}
</div>
