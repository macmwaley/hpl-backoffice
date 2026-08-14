<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-8 space-y-4 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ...($proformaInvoice->quotation ? [['label' => $proformaInvoice->quotation->doc_number, 'url' => route('quotations.show', $proformaInvoice->quotation)]] : []),
            ['label' => $proformaInvoice->doc_number, 'url' => null],
        ]" />

        <div class="flex items-center justify-between">
            <h1 class="text-xl font-semibold">{{ $proformaInvoice->doc_number }}</h1>
            <x-status-badge :status="$proformaInvoice->status" />
        </div>

        <dl class="grid grid-cols-2 gap-2 text-sm">
            <dt class="text-gray-500">Client</dt>
            <dd>{{ $proformaInvoice->client->name }}</dd>
            <dt class="text-gray-500">Invoice date</dt>
            <dd>{{ $proformaInvoice->invoice_date->toDateString() }}</dd>
            <dt class="text-gray-500">Expires</dt>
            <dd>{{ $proformaInvoice->expiration_date->toDateString() }}</dd>
            @if ($proformaInvoice->is_vat_exempt)
                <dt class="text-gray-500">VAT</dt>
                <dd class="font-medium text-amber-600">Exempt</dd>
            @endif
        </dl>

        {{--
            Explicit @if($proformaInvoice->status === '...') guards around
            every @can, from the start — not added after a bug report.
            Gate::before grants Director/IT Officer every ability on name
            alone, so ProformaInvoicePolicy's own FROM-status checks never
            even run for them; @can alone would show a transition button
            that's actually invalid from the document's current status and
            hit a raw 403 on click (see CLAUDE.md — this exact bug already
            happened once on the Quotation show page, caught only via live
            testing). ProformaInvoice::TERMINAL_STATUSES is the single
            source of truth for the void check, shared with
            ProformaInvoiceController::ensureNotTerminal().
        --}}
        <div class="flex flex-wrap gap-2">
            @can('view', $proformaInvoice)
                <a href="{{ route('proforma-invoices.pdf', $proformaInvoice) }}" target="_blank" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium">View PDF</a>
            @endcan

            @if ($proformaInvoice->status === 'draft')
                @can('send', $proformaInvoice)
                    <div>
                        <form method="POST" action="{{ route('proforma-invoices.send', $proformaInvoice) }}">
                            @csrf
                            <button type="submit" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-white">Send to client</button>
                        </form>
                        <p class="mt-1 text-xs text-gray-500">Downloads the PDF and marks this Pro Forma as sent — refresh to see the updated status.</p>
                    </div>
                @endcan
            @endif

            @if ($proformaInvoice->status === 'sent')
                @can('fulfilled', $proformaInvoice)
                    <form method="POST" action="{{ route('proforma-invoices.fulfilled', $proformaInvoice) }}">
                        @csrf
                        <button type="submit" class="rounded-md bg-teal-600 px-3 py-2 text-sm font-medium text-white">Mark fulfilled</button>
                    </form>
                @endcan
            @endif

            @if (! in_array($proformaInvoice->status, \App\Models\ProformaInvoice::TERMINAL_STATUSES, true))
                @can('void', $proformaInvoice)
                    <form method="POST" action="{{ route('proforma-invoices.void', $proformaInvoice) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="text" name="reason" placeholder="Reason for voiding…" required class="rounded-md border-gray-300 text-sm shadow-sm">
                        <button type="submit" class="rounded-md border border-red-300 px-3 py-2 text-sm font-medium text-red-700">Void</button>
                    </form>
                @endcan
            @endif

            {{--
                Prefill convenience only, not an exclusive conversion —
                unlike Quote→Pro Forma this never changes this Pro Forma's
                status, so the button stays visible (and creating another
                Delivery Note stays possible) for every future visit while
                still Fulfilled, e.g. for partial/repeat deliveries against
                the same Pro Forma.
            --}}
            @if ($proformaInvoice->status === 'fulfilled')
                @can('create', App\Models\DeliveryNote::class)
                    <a href="{{ route('delivery-notes.create', ['proforma_invoice_id' => $proformaInvoice->id]) }}" class="rounded-md bg-purple-600 px-3 py-2 text-sm font-medium text-white">Create Delivery Note</a>
                @endcan
            @endif
        </div>

        <table class="w-full text-sm">
            <thead>
                <tr class="border-b text-left text-gray-500">
                    <th class="py-1">Description</th>
                    <th class="py-1">Qty</th>
                    <th class="py-1">Unit price (incl. VAT)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($proformaInvoice->lineItems as $line)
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
