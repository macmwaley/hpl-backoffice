<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\ProformaInvoice;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mirrors App\Livewire\QuotationsIndex exactly — same query-scoping
 * (role-based base query, then search/status/branch filters composing on
 * top via chained where()s), same reason a Livewire component owns this
 * rather than the page-hosting controller (live wire:model bindings for
 * search-as-you-type and filter dropdowns need a component, not a plain
 * Blade view). The one structural difference: sorts by invoice_date
 * (ProformaInvoice has no quote_date equivalent).
 */
class ProformaInvoicesIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $branchFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', ProformaInvoice::class);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingBranchFilter(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function branches(): Collection
    {
        return Branch::query()->orderBy('code')->get();
    }

    private function proformaInvoices(): LengthAwarePaginator
    {
        $user = Auth::user();
        $isCrossBranch = in_array($user->role, ['director', 'it_officer'], true);

        $query = match (true) {
            $isCrossBranch => ProformaInvoice::query(),
            $user->role === 'branch_manager' => ProformaInvoice::where('branch_id', $user->branch_id),
            default => ProformaInvoice::where('created_by', $user->id),
        };

        $term = trim($this->search);
        if ($term !== '') {
            $query->where(function ($inner) use ($term) {
                $inner->where('doc_number', 'like', "%{$term}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$term}%"));
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        // Branch filter is only rendered in the UI for Director/IT Officer
        // — everyone else's query is already scoped to one branch, so this
        // guard keeps that a server-side guarantee rather than something
        // only enforced by hiding the <select> (same reasoning as
        // QuotationsIndex::quotations()).
        if ($isCrossBranch && $this->branchFilter !== '') {
            $query->where('branch_id', $this->branchFilter);
        }

        return $query->with(['client', 'branch', 'creator'])
            ->latest('invoice_date')
            ->paginate(20);
    }

    public function render()
    {
        return view('livewire.proforma-invoices-index', [
            'proformaInvoices' => $this->proformaInvoices(),
        ]);
    }
}
