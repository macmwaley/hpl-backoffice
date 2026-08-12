<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Quotations</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-4">
            @can('create', App\Models\Quotation::class)
                <a href="{{ route('quotations.create') }}" class="inline-block rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white">
                    New Quotation
                </a>
            @endcan

            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500">
                        <tr>
                            <th class="px-4 py-2">Number</th>
                            <th class="px-4 py-2">Client</th>
                            <th class="px-4 py-2">Branch</th>
                            <th class="px-4 py-2">Created by</th>
                            <th class="px-4 py-2">Date</th>
                            <th class="px-4 py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($quotations as $quotation)
                            <tr>
                                <td class="px-4 py-2">
                                    <a href="{{ route('quotations.show', $quotation) }}" class="font-medium text-blue-600">
                                        {{ $quotation->doc_number }}
                                    </a>
                                </td>
                                <td class="px-4 py-2">{{ $quotation->client->name }}</td>
                                <td class="px-4 py-2">{{ $quotation->branch->code }}</td>
                                <td class="px-4 py-2">{{ $quotation->creator->name }}</td>
                                <td class="px-4 py-2">{{ $quotation->quote_date->toDateString() }}</td>
                                <td class="px-4 py-2 capitalize">{{ $quotation->status }}</td>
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
    </div>
</x-app-layout>
