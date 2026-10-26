<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Clients</h2>
    </x-slot>

    <div class="py-6 max-w-5xl mx-auto px-4 space-y-4">
        <form method="GET" class="flex gap-2">
            <input name="q" value="{{ $search }}" placeholder="Search clients…" class="block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
            <button class="rounded-md bg-brand-600 px-4 py-2 text-white">Search</button>
        </form>
        <div class="overflow-hidden rounded-md border border-gray-200 bg-white">
            @forelse ($clients as $client)
                <div class="flex flex-col gap-2 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div class="font-medium">{{ $client->name }}</div>
                        <div class="text-sm text-gray-500">
                            KRA PIN: {{ $client->pin ?: '—' }} · {{ $client->phone ?: 'No phone' }} · {{ $client->email ?: 'No email' }}
                        </div>
                    </div>
                    @can('update', $client)
                        <a href="{{ route('clients.edit', $client) }}" class="text-sm font-medium text-brand-600">Edit client</a>
                    @endcan
                </div>
            @empty
                <p class="p-4 text-sm text-gray-500">No clients found.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
