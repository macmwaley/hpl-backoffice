<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Shared sort-toggle behavior for the three document indexes (Quotations/
 * Pro Formas/Delivery Notes) — same reasoning as <x-status-badge>: one
 * implementation, not three copies that can drift.
 *
 * Two entry points into the same state (sortField/sortDirection), matching
 * the two controls the mobile-first pattern needs: sortBy() toggles
 * ascending/descending when a desktop column header is clicked again on
 * the same field; sortByOption() sets both at once from the mobile
 * dropdown's combined "field:direction" option value, since a <select>
 * naturally offers "Date (Newest first)"/"Date (Oldest first)" as distinct
 * choices rather than a toggle.
 *
 * applySort() is the actual query integration point — called as one more
 * clause on the same builder each index already has search/status/branch
 * filters applied to, so sorting composes with that chain rather than
 * running as a separate code path.
 */
trait Sortable
{
    public string $sortField = '';

    public string $sortDirection = 'desc';

    public function sortBy(string $field): void
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    public function sortByOption(string $option): void
    {
        [$field, $direction] = array_pad(explode(':', $option, 2), 2, 'desc');

        $this->sortField = $field;
        $this->sortDirection = in_array($direction, ['asc', 'desc'], true) ? $direction : 'desc';
        $this->resetPage();
    }

    /**
     * 'client' is handled specially — every one of the three document
     * tables has a client_id FK to the same clients table but no
     * denormalized client-name column to sort on directly, so it needs a
     * join. Every other entry in $sortableColumns is a plain native column
     * on the model's own table, ordered directly.
     *
     * @param  list<string>  $sortableColumns  Native column names this index allows sorting by, besides 'client'.
     */
    protected function applySort(Builder $query, array $sortableColumns): Builder
    {
        if ($this->sortField === 'client') {
            $table = $query->getModel()->getTable();

            return $query->join('clients', 'clients.id', '=', "{$table}.client_id")
                ->orderBy('clients.name', $this->sortDirection)
                ->select("{$table}.*");
        }

        if (in_array($this->sortField, $sortableColumns, true)) {
            return $query->orderBy($this->sortField, $this->sortDirection);
        }

        return $query;
    }
}
