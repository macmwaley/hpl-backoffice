<?php

namespace App\Livewire;

use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Simpler than QuotationsIndex/ProformaInvoicesIndex/DeliveryNotesIndex —
 * the catalogue is single and central, not branch-scoped, and
 * ProductPolicy::viewAny() is true for every role, so there's no
 * role-based base query to branch on and no branch filter to gate. Just
 * live search across name/brand/model.
 */
class ProductsIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Product::class);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    private function products(): LengthAwarePaginator
    {
        $term = trim($this->search);

        return Product::query()
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', "%{$term}%")
                        ->orWhere('brand', 'like', "%{$term}%")
                        ->orWhere('model', 'like', "%{$term}%");
                });
            })
            ->orderBy('name')
            ->paginate(20);
    }

    public function render()
    {
        return view('livewire.products-index', [
            'products' => $this->products(),
        ]);
    }
}
