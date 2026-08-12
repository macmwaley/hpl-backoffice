<?php

namespace App\Livewire;

use App\Models\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * M2 Spec §1: search-as-you-type + inline creation, meant to be embedded
 * directly in the (future, M2 step 4) quotation form rather than used as a
 * standalone page — sales staff don't manage clients separately from the
 * act of quoting.
 *
 * The live search results double as the "did you mean X?" duplicate check:
 * there's no separate duplicate-detection step, since the same query that
 * powers search-as-you-type already surfaces near-matches before a user
 * commits to "create new" — a soft nudge, not a hard block, per the spec.
 */
class ClientPicker extends Component
{
    public string $search = '';

    public bool $showCreateForm = false;

    public string $name = '';

    public string $type = 'individual';

    public ?string $pin = null;

    public ?string $phone = null;

    public ?string $email = null;

    public ?string $address = null;

    public bool $taxExempt = false;

    #[Computed]
    public function results(): Collection
    {
        if (trim($this->search) === '') {
            return collect();
        }

        return Client::query()
            ->where('name', 'like', '%'.trim($this->search).'%')
            ->orderBy('name')
            ->limit(10)
            ->get();
    }

    public function selectClient(string $clientId): void
    {
        $client = Client::findOrFail($clientId);

        $this->dispatch('client-selected', clientId: $client->id);

        $this->reset(['search', 'showCreateForm']);
    }

    public function openCreateForm(): void
    {
        $this->name = trim($this->search);
        $this->showCreateForm = true;
    }

    public function cancelCreateForm(): void
    {
        $this->reset(['showCreateForm', 'name', 'type', 'pin', 'phone', 'email', 'address', 'taxExempt']);
    }

    public function save(): void
    {
        Gate::authorize('create', Client::class);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['individual', 'corporate'])],
            'pin' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'taxExempt' => ['boolean'],
        ]);

        $client = Client::create([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'pin' => $validated['pin'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'address' => $validated['address'],
            'tax_exempt' => $validated['taxExempt'],
        ]);

        $this->dispatch('client-selected', clientId: $client->id);

        $this->reset(['search', 'showCreateForm', 'name', 'type', 'pin', 'phone', 'email', 'address', 'taxExempt']);
    }

    public function render()
    {
        return view('livewire.client-picker');
    }
}
