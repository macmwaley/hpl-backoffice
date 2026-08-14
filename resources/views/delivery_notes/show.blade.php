<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-8 space-y-4 sm:px-6 lg:px-8">
        <x-breadcrumbs :items="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Delivery Notes', 'url' => route('delivery-notes.index')],
            ['label' => $deliveryNote->doc_number, 'url' => null],
        ]" />

        <div class="flex items-center justify-between">
            <h1 class="text-xl font-semibold">{{ $deliveryNote->doc_number }}</h1>
            <x-status-badge :status="$deliveryNote->status" />
        </div>

        <dl class="grid grid-cols-2 gap-2 text-sm">
            <dt class="text-gray-500">Client</dt>
            <dd>{{ $deliveryNote->client->name }}</dd>
            <dt class="text-gray-500">Branch</dt>
            <dd>{{ $deliveryNote->branch->code }}</dd>
            <dt class="text-gray-500">Issue date</dt>
            <dd>{{ $deliveryNote->issue_date->toDateString() }}</dd>
            @if ($deliveryNote->received_by_name)
                <dt class="text-gray-500">Received by</dt>
                <dd>{{ $deliveryNote->received_by_name }}</dd>
            @endif
            @if ($deliveryNote->proformaInvoice)
                <dt class="text-gray-500">Source Pro Forma</dt>
                <dd>
                    <a href="{{ route('proforma-invoices.show', $deliveryNote->proformaInvoice) }}" class="text-brand-600 underline">
                        {{ $deliveryNote->proformaInvoice->doc_number }}
                    </a>
                </dd>
            @endif
        </dl>

        {{--
            Explicit @if($deliveryNote->status === '...') guards around every
            @can, from the start — same reasoning as the Quotation/Pro Forma
            show pages: Gate::before grants Director/IT Officer every ability
            on name alone, so DeliveryNotePolicy's own FROM-status checks
            never even run for them. DeliveryNote::TERMINAL_STATUSES is the
            single source of truth for the void check, shared with
            DeliveryNoteController::ensureNotTerminal().
        --}}
        <div class="flex flex-wrap gap-2">
            @can('view', $deliveryNote)
                <a href="{{ route('delivery-notes.pdf', $deliveryNote) }}" target="_blank" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium">View PDF</a>
            @endcan

            @if ($deliveryNote->status === 'draft')
                @can('issued', $deliveryNote)
                    <div>
                        <form method="POST" action="{{ route('delivery-notes.issued', $deliveryNote) }}">
                            @csrf
                            <button type="submit" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-white">Mark issued</button>
                        </form>
                        <p class="mt-1 text-xs text-gray-500">Downloads the PDF and marks this Delivery Note as issued — refresh to see the updated status.</p>
                    </div>
                @endcan
            @endif

            @if (! in_array($deliveryNote->status, \App\Models\DeliveryNote::TERMINAL_STATUSES, true))
                @can('void', $deliveryNote)
                    <form method="POST" action="{{ route('delivery-notes.void', $deliveryNote) }}" class="flex items-center gap-2">
                        @csrf
                        <input type="text" name="reason" placeholder="Reason for voiding…" required class="rounded-md border-gray-300 text-sm shadow-sm">
                        <button type="submit" class="rounded-md border border-red-300 px-3 py-2 text-sm font-medium text-red-700">Void</button>
                    </form>
                @endcan
            @endif
        </div>

        <table class="w-full text-sm">
            <thead>
                <tr class="border-b text-left text-gray-500">
                    <th class="py-1">Description</th>
                    <th class="py-1">Qty issued</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deliveryNote->lineItems as $line)
                    <tr class="border-b">
                        <td class="py-1">{{ $line->description }}</td>
                        <td class="py-1">{{ $line->quantity_issued }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-app-layout>
