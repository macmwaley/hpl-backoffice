<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-8 space-y-4 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Quotations', 'url' => route('quotations.index')],
            ['label' => $quotation->doc_number, 'url' => null],
        ]" />

        <div class="flex items-center justify-between">
            <h1 class="text-xl font-semibold">{{ $quotation->doc_number }}</h1>
            <x-status-badge :status="$quotation->status" />
        </div>

        <dl class="grid grid-cols-2 gap-2 text-sm">
            <dt class="text-gray-500">Client</dt>
            <dd>{{ $quotation->client->name }}</dd>
            <dt class="text-gray-500">Quote date</dt>
            <dd>{{ $quotation->quote_date->toDateString() }}</dd>
            <dt class="text-gray-500">Validity</dt>
            <dd>{{ $quotation->validity_days }} days</dd>
            @if ($quotation->is_vat_exempt)
                <dt class="text-gray-500">VAT</dt>
                <dd class="font-medium text-amber-600">Exempt</dd>
            @endif
        </dl>

        {{--
            Bug fix (live LAN testing, round 4): @can alone isn't enough here.
            Gate::before grants Director/IT Officer every ability on name
            alone, so QuotationPolicy's own FROM-status checks never even
            run for them — the exact same class of bug QuotationController's
            ensureStatus()/ensureNotTerminal() guards exist to close on the
            controller side (see that class's docblock). The view needs the
            same independent status check, or those two roles see action
            buttons for transitions that are actually invalid from the
            document's current status and hit a raw 403 on click.
            Quotation::TERMINAL_STATUSES is the single source of truth for
            the void check, shared with QuotationController::ensureNotTerminal().
        --}}
        <div class="flex flex-wrap gap-2">
            @can('update', $quotation)
                <a href="{{ route('quotations.edit', $quotation) }}" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium">Edit</a>
            @endcan

            @can('view', $quotation)
                <a href="{{ route('quotations.pdf', $quotation) }}" target="_blank" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium">View PDF</a>
            @endcan

            @if ($quotation->status === 'draft')
                @can('send', $quotation)
                    <div>
                        <form method="POST" action="{{ route('quotations.send', $quotation) }}">
                            @csrf
                            <button type="submit" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-white">Send to client</button>
                        </form>
                        <p class="mt-1 text-xs text-gray-500">Downloads the PDF and marks this quotation as sent — refresh to see the updated status.</p>
                    </div>
                @endcan
            @endif

            @if ($quotation->status === 'sent')
                @can('accept', $quotation)
                    <form method="POST" action="{{ route('quotations.accept', $quotation) }}">
                        @csrf
                        <button type="submit" class="rounded-md bg-green-600 px-3 py-2 text-sm font-medium text-white">Mark accepted</button>
                    </form>
                @endcan

                @can('reject', $quotation)
                    <form method="POST" action="{{ route('quotations.reject', $quotation) }}">
                        @csrf
                        <button type="submit" class="rounded-md border border-red-300 px-3 py-2 text-sm font-medium text-red-700">Mark rejected</button>
                    </form>
                @endcan
            @endif

            @if (! in_array($quotation->status, \App\Models\Quotation::TERMINAL_STATUSES, true))
                @can('void', $quotation)
                    <form method="POST" action="{{ route('quotations.void', $quotation) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="text" name="reason" placeholder="Reason for voiding…" required class="rounded-md border-gray-300 text-sm shadow-sm">
                        <button type="submit" class="rounded-md border border-red-300 px-3 py-2 text-sm font-medium text-red-700">Void</button>
                    </form>
                @endcan
            @endif

            @if ($quotation->status === 'accepted')
                @can('convert', [App\Models\ProformaInvoice::class, $quotation])
                    <form method="POST" action="{{ route('quotations.convert', $quotation) }}">
                        @csrf
                        <button type="submit" class="rounded-md bg-purple-600 px-3 py-2 text-sm font-medium text-white">Convert to Pro Forma</button>
                    </form>
                @endcan
            @endif
        </div>

        @if ($quotation->status === 'converted' && $quotation->proformaInvoice)
            <p class="text-sm text-gray-600">Converted to Pro Forma <a href="{{ route('proforma-invoices.show', $quotation->proformaInvoice) }}" class="font-medium text-brand-600 underline">{{ $quotation->proformaInvoice->doc_number }}</a>.</p>
        @endif

        <table class="w-full text-sm">
            <thead>
                <tr class="border-b text-left text-gray-500">
                    <th class="py-1">Description</th>
                    <th class="py-1">Qty</th>
                    <th class="py-1">Unit price (incl. VAT)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($quotation->lineItems as $line)
                    <tr class="border-b">
                        <td class="py-1">{{ $line->description }}</td>
                        <td class="py-1">{{ $line->quantity }}</td>
                        <td class="py-1">{{ number_format($line->unit_price_incl_vat, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-app-layout>
