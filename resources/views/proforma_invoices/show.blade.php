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

        <div class="flex flex-wrap gap-2">
            @can('view', $proformaInvoice)
                <a href="{{ route('proforma-invoices.pdf', $proformaInvoice) }}" target="_blank" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium">View PDF</a>
            @endcan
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
