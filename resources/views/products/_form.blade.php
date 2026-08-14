{{--
    Shared by create.blade.php and edit.blade.php, same precedent as
    users/_form.blade.php. $product is null on create — old()'s second
    argument falls back to the existing value on edit and to '' otherwise.

    No `active` field here, by design — same as Users: managed only via
    the index page's Deactivate/Reactivate toggle, never a plain checkbox
    on this form, so it can't be silently flipped as a side effect of an
    unrelated edit.
--}}
<div>
    <label for="name" class="block text-sm font-medium text-gray-700">Name</label>
    <input id="name" name="name" type="text" value="{{ old('name', $product?->name) }}" required class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
    @error('name') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div>
        <label for="brand" class="block text-sm font-medium text-gray-700">Brand (optional)</label>
        <input id="brand" name="brand" type="text" value="{{ old('brand', $product?->brand) }}" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
        @error('brand') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="model" class="block text-sm font-medium text-gray-700">Model (optional)</label>
        <input id="model" name="model" type="text" value="{{ old('model', $product?->model) }}" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
        @error('model') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
    </div>
</div>

<div>
    <label for="category" class="block text-sm font-medium text-gray-700">Category (optional)</label>
    <input id="category" name="category" type="text" value="{{ old('category', $product?->category) }}" class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
    @error('category') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>

<div>
    <label for="unit_price" class="block text-sm font-medium text-gray-700">Unit price (VAT-inclusive)</label>
    <input id="unit_price" name="unit_price" type="number" step="0.01" min="0" value="{{ old('unit_price', $product?->unit_price) }}" required class="mt-1 block w-full min-h-[44px] rounded-md border-gray-300 shadow-sm">
    @error('unit_price') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
</div>

<div class="flex items-center gap-2">
    <input id="is_service" name="is_service" type="checkbox" value="1" @checked(old('is_service', $product?->is_service)) class="h-5 w-5">
    <label for="is_service" class="text-sm text-gray-700">This is a service, not a physical product</label>
</div>
