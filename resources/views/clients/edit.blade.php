<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Edit client</h2></x-slot>
    <div class="py-6 max-w-3xl mx-auto px-4">
        @if (session('success'))<div class="mb-4 rounded-md bg-green-50 p-3 text-sm text-green-800">{{ session('success') }}</div>@endif
        <form method="POST" action="{{ route('clients.update', $client) }}" class="space-y-4 rounded-md bg-white p-5 shadow">
            @csrf @method('PUT')
            <div><label class="block text-sm font-medium">Name</label><input name="name" value="{{ old('name', $client->name) }}" required class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300"></div>
            <div><label class="block text-sm font-medium">Type</label><select name="type" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300"><option value="individual" @selected(old('type', $client->type)==='individual')>Individual</option><option value="corporate" @selected(old('type', $client->type)==='corporate')>Corporate</option></select></div>
            <div><label class="block text-sm font-medium">KRA PIN</label><input name="pin" value="{{ old('pin', $client->pin) }}" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300"></div>
            <div class="grid gap-4 sm:grid-cols-2"><div><label class="block text-sm font-medium">Phone</label><input name="phone" value="{{ old('phone', $client->phone) }}" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300"></div><div><label class="block text-sm font-medium">Email</label><input type="email" name="email" value="{{ old('email', $client->email) }}" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300"></div></div>
            <div><label class="block text-sm font-medium">Address</label><textarea name="address" rows="3" class="mt-1 block w-full rounded-md border-gray-300">{{ old('address', $client->address) }}</textarea></div>
            <label class="flex items-center gap-2"><input type="hidden" name="tax_exempt" value="0"><input type="checkbox" name="tax_exempt" value="1" @checked(old('tax_exempt', $client->tax_exempt))><span class="text-sm">VAT exempt</span></label>
            @if ($errors->any())<div class="text-sm text-red-600">{{ $errors->first() }}</div>@endif
            <div class="flex gap-2"><button class="rounded-md bg-brand-600 px-4 py-2 text-white">Save changes</button><a href="{{ route('clients.index') }}" class="rounded-md border px-4 py-2">Back</a></div>
        </form>
    </div>
</x-app-layout>
