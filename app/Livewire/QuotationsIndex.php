<?php

namespace App\Livewire;

use App\Livewire\Concerns\Sortable;
use App\Models\Branch;
use App\Models\Quotation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Quotations Index round: the Policy Spec §2 query-scoping match() that used
 * to live in QuotationController::index() now lives here — same rule, moved
 * because live search-as-you-type and filter dropdowns need wire:model, not
 * a full page reload per keystroke. Same precedent as QuotationForm: the
 * Livewire component authorizes itself in mount() rather than the
 * page-hosting controller action (see QuotationController::index()'s
 * docblock).
 */
class QuotationsIndex extends Component
{
    use Sortable, WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $branchFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Quotation::class);

        // Matches the previous hardcoded ->latest('quote_date') — sorting
        // is additive, not a behavior change for anyone who never touches
        // the new controls.
        $this->sortField = 'quote_date';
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

    /**
     * @return array<string, string>
     */
    public function sortOptions(): array
    {
        return [
            'quote_date:desc' => 'Date (Newest first)',
            'quote_date:asc' => 'Date (Oldest first)',
            'doc_number:asc' => 'Number (A–Z)',
            'doc_number:desc' => 'Number (Z–A)',
            'client:asc' => 'Client (A–Z)',
            'client:desc' => 'Client (Z–A)',
            'status:asc' => 'Status (A–Z)',
        ];
    }

    private function quotations(): LengthAwarePaginator
    {
        $user = Auth::user();
        $isCrossBranch = in_array($user->role, ['director', 'it_officer'], true);

        $query = match (true) {
            $isCrossBranch => Quotation::query(),
            $user->role === 'branch_manager' => Quotation::where('branch_id', $user->branch_id),
            default => Quotation::where('created_by', $user->id),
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
        // (the only roles with a cross-branch base query above) — everyone
        // else's query is already scoped to one branch, so this guard keeps
        // that a server-side guarantee rather than something only enforced
        // by hiding the <select>.
        if ($isCrossBranch && $this->branchFilter !== '') {
            $query->where('branch_id', $this->branchFilter);
        }

        $query = $this->applySort($query, ['doc_number', 'quote_date', 'status']);

        return $query->with(['client', 'branch', 'creator'])
            ->paginate(20);
    }

    public function render()
    {
        return view('livewire.quotations-index', [
            'quotations' => $this->quotations(),
        ]);
    }
}
