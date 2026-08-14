<div class="space-y-2" wire:key="client-picker">
    @if (! $showCreateForm)
        <div>
            <label for="client-search" class="block text-sm font-medium text-gray-700">Client</label>
            <input
                id="client-search"
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Search clients by name…"
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
                autocomplete="off"
            >

            @if (trim($search) !== '')
                <ul class="mt-1 divide-y divide-gray-100 rounded-md border border-gray-200">
                    @forelse ($this->results as $client)
                        <li>
                            <button
                                type="button"
                                wire:click="selectClient('{{ $client->id }}')"
                                class="block w-full px-3 py-2 text-left hover:bg-gray-50"
                            >
                                <span class="font-medium">{{ $client->name }}</span>
                                <span class="text-sm text-gray-500">({{ $client->type }})</span>
                            </button>
                        </li>
                    @empty
                        <li class="px-3 py-2 text-sm text-gray-500">No matching clients.</li>
                    @endforelse
                    <li>
                        <button
                            type="button"
                            wire:click="openCreateForm"
                            class="block w-full px-3 py-2 text-left font-medium text-brand-600 hover:bg-brand-50"
                        >
                            + Create new client "{{ $search }}"
                        </button>
                    </li>
                </ul>
            @endif
        </div>
    @else
        <form wire:submit="save" class="space-y-3 rounded-md border border-gray-200 p-4">
            <div>
                <label for="client-name" class="block text-sm font-medium text-gray-700">Name</label>
                <input id="client-name" type="text" wire:model="name" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('name') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>

            <div>
                <label for="client-type" class="block text-sm font-medium text-gray-700">Type</label>
                <select id="client-type" wire:model="type" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <option value="individual">Individual</option>
                    <option value="corporate">Corporate</option>
                </select>
            </div>

            @if ($type === 'corporate')
                <div>
                    <label for="client-pin" class="block text-sm font-medium text-gray-700">KRA PIN</label>
                    <input id="client-pin" type="text" wire:model="pin" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                </div>
            @endif

            <div>
                <label for="client-phone" class="block text-sm font-medium text-gray-700">Phone</label>
                <input id="client-phone" type="text" wire:model="phone" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
            </div>

            <div>
                <label for="client-email" class="block text-sm font-medium text-gray-700">Email</label>
                <input id="client-email" type="email" wire:model="email" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('email') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>

            <div>
                <label for="client-address" class="block text-sm font-medium text-gray-700">Address</label>
                <textarea id="client-address" wire:model="address" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"></textarea>
            </div>

            <div class="flex items-center gap-2">
                <input id="client-tax-exempt" type="checkbox" wire:model="taxExempt">
                <label for="client-tax-exempt" class="text-sm text-gray-700">VAT-exempt client (e.g. NGO under tax withholding)</label>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-white">Save client</button>
                <button type="button" wire:click="cancelCreateForm" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700">Cancel</button>
            </div>
        </form>
    @endif
</div>
