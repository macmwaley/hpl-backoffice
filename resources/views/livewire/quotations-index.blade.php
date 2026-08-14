<div class="space-y-4">
    @can('create', App\Models\Quotation::class)
        <a
            href="{{ route('quotations.create') }}"
            wire:navigate
            class="inline-flex min-h-[44px] items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white"
        >
            New Quotation
        </a>
    @endcan

    {{--
        Quotations Index round §5: mobile-first filter row — stacks full
        width below sm:/640px, goes horizontal (wrapping, not scrolling) at
        sm: and up. Search + status filter + (director/IT-only) branch
        filter all compose together against the same already-scoped query,
        not either/or — see QuotationsIndex::quotations().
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
            @foreach (['draft', 'sent', 'accepted', 'converted', 'rejected', 'expired', 'voided'] as $status)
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

    {{--
        Mobile-first standard: stacked cards below sm:, same pattern as
        quotation-form.blade.php's line-item cards — doc number and status
        badge both visible without scrolling, which is the exact thing that
        was broken (§1: Status silently pushed off-screen by the old
        6-column table on a narrow viewport).
    --}}
    <div class="space-y-3 sm:hidden">
        @forelse ($quotations as $quotation)
            <a
                href="{{ route('quotations.show', $quotation) }}"
                wire:navigate
                class="block min-h-[44px] rounded-md border border-gray-200 bg-white p-3 shadow-sm"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="font-medium text-brand-600">{{ $quotation->doc_number }}</span>
                    <x-status-badge :status="$quotation->status" />
                </div>
                <dl class="mt-2 space-y-1 text-sm text-gray-600">
                    <div class="flex justify-between gap-2"><dt>Client</dt><dd class="text-right">{{ $quotation->client->name }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Branch</dt><dd>{{ $quotation->branch->code }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Created by</dt><dd class="text-right">{{ $quotation->creator->name }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Date</dt><dd>{{ $quotation->quote_date->toDateString() }}</dd></div>
                </dl>
            </a>
        @empty
            <p class="rounded-md border border-gray-200 bg-white p-4 text-center text-sm text-gray-500">No quotations in scope yet.</p>
        @endforelse
    </div>

    {{-- sm:/640px and up: table, unchanged in structure from before this round. --}}
    <div class="hidden overflow-hidden bg-white shadow-sm sm:block sm:rounded-lg">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <x-sortable-header field="doc_number" label="Number" :sort-field="$sortField" :sort-direction="$sortDirection" />
                    <x-sortable-header field="client" label="Client" :sort-field="$sortField" :sort-direction="$sortDirection" />
                    <th class="px-4 py-2">Branch</th>
                    <th class="px-4 py-2">Created by</th>
                    <x-sortable-header field="quote_date" label="Date" :sort-field="$sortField" :sort-direction="$sortDirection" />
                    <x-sortable-header field="status" label="Status" :sort-field="$sortField" :sort-direction="$sortDirection" />
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($quotations as $quotation)
                    <tr>
                        <td class="px-4 py-2">
                            <a href="{{ route('quotations.show', $quotation) }}" wire:navigate class="font-medium text-brand-600">
                                {{ $quotation->doc_number }}
                            </a>
                        </td>
                        <td class="px-4 py-2">{{ $quotation->client->name }}</td>
                        <td class="px-4 py-2">{{ $quotation->branch->code }}</td>
                        <td class="px-4 py-2">{{ $quotation->creator->name }}</td>
                        <td class="px-4 py-2">{{ $quotation->quote_date->toDateString() }}</td>
                        <td class="px-4 py-2"><x-status-badge :status="$quotation->status" /></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-gray-500">No quotations in scope yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $quotations->links() }}
</div>
