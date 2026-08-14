<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\DeliveryNote;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mirrors QuotationsIndex/ProformaInvoicesIndex exactly — same
 * query-scoping/search/status-filter/branch-filter pattern. The one
 * structural difference: ownership is keyed on issued_by, not created_by
 * (matching DeliveryNotePolicy::view()), and sorts by issue_date.
 */
class DeliveryNotesIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $branchFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', DeliveryNote::class);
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

    private function deliveryNotes(): LengthAwarePaginator
    {
        $user = Auth::user();
        $isCrossBranch = in_array($user->role, ['director', 'it_officer'], true);

        $query = match (true) {
            $isCrossBranch => DeliveryNote::query(),
            $user->role === 'branch_manager' => DeliveryNote::where('branch_id', $user->branch_id),
            default => DeliveryNote::where('issued_by', $user->id),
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
        // guard keeps that a server-side guarantee (same reasoning as
        // QuotationsIndex/ProformaInvoicesIndex).
        if ($isCrossBranch && $this->branchFilter !== '') {
            $query->where('branch_id', $this->branchFilter);
        }

        return $query->with(['client', 'branch', 'issuedBy'])
            ->latest('issue_date')
            ->paginate(20);
    }

    public function render()
    {
        return view('livewire.delivery-notes-index', [
            'deliveryNotes' => $this->deliveryNotes(),
        ]);
    }
}
