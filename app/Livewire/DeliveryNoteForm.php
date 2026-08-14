<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\Product;
use App\Models\ProformaInvoice;
use App\Services\DocumentNumberService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Create-only — there's no edit route/policy update() UI built for Delivery
 * Note (same minimal scope as Pro Forma: no dirty-tracking, no edit mode).
 * Simpler than QuotationForm in the ways the schema itself is simpler: no
 * pricing/VAT on line items (delivery_note_line_items has no unit price —
 * a dispatch record, not a commercial document), and the source Pro Forma
 * link is genuinely optional, not every delivery traces back to one.
 */
class DeliveryNoteForm extends Component
{
    public ?string $clientId = null;

    public ?string $clientName = null;

    public ?string $branchId = null;

    public ?string $proformaInvoiceId = null;

    public ?string $proformaInvoiceLabel = null;

    public string $proformaSearch = '';

    public ?string $receivedByName = null;

    public string $issueDate = '';

    /** @var list<array{product_id: ?string, product_search: string, description: string, quantity_issued: int}> */
    public array $lineItems = [];

    /**
     * $prefillFrom (already view()-authorized by the controller — see its
     * docblock) is the Pro Forma show page's "Create Delivery Note" prefill
     * button: client, branch, the proforma_invoice_id link, and line items
     * (product + quantity, no pricing to carry since Delivery Note has
     * none) all copied across. Deliberately a one-way copy, not a
     * conversion — unlike Quote→Pro Forma, this never touches the source
     * Pro Forma's status or blocks creating another Delivery Note from it
     * later (a Pro Forma can legitimately have multiple, e.g. partial
     * deliveries).
     */
    public function mount(?ProformaInvoice $prefillFrom = null): void
    {
        Gate::authorize('create', DeliveryNote::class);

        $this->issueDate = now()->toDateString();
        $this->branchId = $prefillFrom?->branch_id ?? Auth::user()->branch_id;

        if ($prefillFrom) {
            $this->clientId = $prefillFrom->client_id;
            $this->clientName = $prefillFrom->client->name;
            $this->proformaInvoiceId = $prefillFrom->id;
            $this->proformaInvoiceLabel = $prefillFrom->doc_number;

            foreach ($prefillFrom->lineItems as $line) {
                $this->lineItems[] = [
                    'product_id' => $line->product_id,
                    'product_search' => '',
                    'description' => $line->description,
                    'quantity_issued' => $line->quantity,
                ];
            }
        }

        if (empty($this->lineItems)) {
            $this->addLineItem();
        }
    }

    public function addLineItem(): void
    {
        $this->lineItems[] = [
            'product_id' => null,
            'product_search' => '',
            'description' => '',
            'quantity_issued' => 1,
        ];
    }

    public function removeLineItem(int $index): void
    {
        unset($this->lineItems[$index]);
        $this->lineItems = array_values($this->lineItems);
    }

    #[On('client-selected')]
    public function onClientSelected(string $clientId): void
    {
        $client = Client::findOrFail($clientId);

        $this->clientId = $client->id;
        $this->clientName = $client->name;
    }

    /**
     * Called directly from the view (not #[Computed] — parameterized per
     * line index, same reasoning as QuotationForm::productResultsFor()).
     * Only physical products, not services — a Delivery Note dispatches
     * goods, so a service line wouldn't make sense to "issue".
     */
    public function productResultsFor(int $index): Collection
    {
        $search = trim($this->lineItems[$index]['product_search'] ?? '');

        if ($search === '') {
            return collect();
        }

        return Product::query()
            ->where('active', true)
            ->where('is_service', false)
            ->where('name', 'like', "%{$search}%")
            ->orderBy('name')
            ->limit(10)
            ->get();
    }

    public function selectProduct(int $index, string $productId): void
    {
        $product = Product::findOrFail($productId);

        $this->lineItems[$index]['product_id'] = $product->id;
        $this->lineItems[$index]['description'] = $product->name;
        $this->lineItems[$index]['product_search'] = '';
    }

    public function clearProduct(int $index): void
    {
        $this->lineItems[$index]['product_id'] = null;
    }

    /**
     * Search-as-you-type against the acting branch's own Pro Formas, same
     * interaction pattern as ClientPicker/productResultsFor() — a plain
     * <select> would work too, but Pro Forma counts per branch can still
     * run to hundreds over time, and this keeps the picking UI consistent
     * with the rest of the form rather than introducing a new pattern.
     */
    #[Computed]
    public function proformaResults(): Collection
    {
        $term = trim($this->proformaSearch);

        if ($term === '') {
            return collect();
        }

        $branchId = Auth::user()->branch_id ?? $this->branchId;

        return ProformaInvoice::query()
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->where('doc_number', 'like', "%{$term}%")
            ->orderByDesc('invoice_date')
            ->limit(10)
            ->get();
    }

    public function selectProforma(string $proformaInvoiceId): void
    {
        $proformaInvoice = ProformaInvoice::findOrFail($proformaInvoiceId);

        $this->proformaInvoiceId = $proformaInvoice->id;
        $this->proformaInvoiceLabel = $proformaInvoice->doc_number;
        $this->proformaSearch = '';
    }

    public function clearProforma(): void
    {
        $this->proformaInvoiceId = null;
        $this->proformaInvoiceLabel = null;
    }

    #[Computed]
    public function branches(): Collection
    {
        return Branch::query()->orderBy('code')->get();
    }

    public function save(): void
    {
        Gate::authorize('create', DeliveryNote::class);

        $user = Auth::user();

        $this->validate([
            'clientId' => ['required', 'exists:clients,id'],
            'branchId' => [Rule::requiredIf($user->branch_id === null), 'nullable', 'exists:branches,id'],
            'proformaInvoiceId' => ['nullable', 'exists:proforma_invoices,id'],
            'receivedByName' => ['nullable', 'string', 'max:255'],
            'issueDate' => ['required', 'date'],
            'lineItems' => ['required', 'array', 'min:1'],
            'lineItems.*.description' => ['required', 'string'],
            'lineItems.*.quantity_issued' => ['required', 'integer', 'min:1'],
        ]);

        $branch = Branch::findOrFail($user->branch_id ?? $this->branchId);

        $deliveryNote = DeliveryNote::create([
            'doc_number' => app(DocumentNumberService::class)->next($branch, 'DN'),
            'proforma_invoice_id' => $this->proformaInvoiceId,
            'branch_id' => $branch->id,
            'client_id' => $this->clientId,
            'issued_by' => $user->id,
            'received_by_name' => $this->receivedByName,
            'issue_date' => $this->issueDate,
            'status' => 'draft',
        ]);

        foreach ($this->lineItems as $line) {
            $deliveryNote->lineItems()->create([
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity_issued' => $line['quantity_issued'],
            ]);
        }

        session()->flash('success', "Delivery Note {$deliveryNote->doc_number} saved successfully.");

        $this->redirect(route('delivery-notes.show', $deliveryNote), navigate: true);
    }

    public function render()
    {
        return view('livewire.delivery-note-form');
    }
}
