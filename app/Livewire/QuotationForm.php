<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Services\DocumentNumberService;
use App\Support\VatCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * M2 Spec §3/§5 step 4: create/edit form, with live-computed (never
 * stored) VAT split per line and a running document total — the same
 * VatCalculator formula the PDF template will use in step 6. Status
 * transitions (send/accept/reject/void/convert) are step 5, not this
 * component; a saved Quotation always starts (or stays) 'draft' here.
 */
class QuotationForm extends Component
{
    public ?Quotation $quotation = null;

    public ?string $clientId = null;

    public ?string $clientName = null;

    public ?string $branchId = null;

    public string $quoteDate = '';

    public int $validityDays = 7;

    public bool $isVatExempt = false;

    /** @var list<array{product_id: ?string, product_search: string, model: ?string, description: string, unit_price_incl_vat: float, quantity: int}> */
    public array $lineItems = [];

    public function mount(?Quotation $quotation = null): void
    {
        if ($quotation) {
            Gate::authorize('update', $quotation);

            $this->quotation = $quotation;
            $this->clientId = $quotation->client_id;
            $this->clientName = $quotation->client->name;
            $this->branchId = $quotation->branch_id;
            $this->quoteDate = $quotation->quote_date->toDateString();
            $this->validityDays = $quotation->validity_days;
            $this->isVatExempt = $quotation->is_vat_exempt;
            $this->lineItems = $quotation->lineItems->map(fn ($line) => [
                'product_id' => $line->product_id,
                'product_search' => '',
                'model' => $line->model,
                'description' => $line->description,
                'unit_price_incl_vat' => (float) $line->unit_price_incl_vat,
                'quantity' => $line->quantity,
            ])->all();

            return;
        }

        Gate::authorize('create', Quotation::class);

        $this->quoteDate = now()->toDateString();
        $this->branchId = Auth::user()->branch_id;
        $this->addLineItem();
    }

    public function addLineItem(): void
    {
        $this->lineItems[] = [
            'product_id' => null,
            'product_search' => '',
            'model' => null,
            'description' => '',
            'unit_price_incl_vat' => 0,
            'quantity' => 1,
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
        $this->isVatExempt = $client->tax_exempt;
    }

    /**
     * Called directly from the view (not #[Computed] — it's parameterized
     * per line index, so Livewire's zero-arg computed caching doesn't fit).
     */
    public function productResultsFor(int $index): Collection
    {
        $search = trim($this->lineItems[$index]['product_search'] ?? '');

        if ($search === '') {
            return collect();
        }

        return Product::query()
            ->where('active', true)
            ->where('name', 'like', "%{$search}%")
            ->orderBy('name')
            ->limit(10)
            ->get();
    }

    public function selectProduct(int $index, string $productId): void
    {
        $product = Product::findOrFail($productId);

        $this->lineItems[$index]['product_id'] = $product->id;
        $this->lineItems[$index]['model'] = $product->model;
        $this->lineItems[$index]['description'] = $product->name;
        $this->lineItems[$index]['unit_price_incl_vat'] = (float) $product->unit_price;
        $this->lineItems[$index]['product_search'] = '';
    }

    public function clearProduct(int $index): void
    {
        $this->lineItems[$index]['product_id'] = null;
    }

    #[Computed]
    public function computedLineItems(): array
    {
        return collect($this->lineItems)->map(fn (array $line) => [
            ...$line,
            ...VatCalculator::forLine(
                (float) ($line['unit_price_incl_vat'] ?: 0),
                (int) ($line['quantity'] ?: 0),
                $this->isVatExempt
            ),
        ])->all();
    }

    #[Computed]
    public function totals(): array
    {
        return VatCalculator::forDocument($this->lineItems, $this->isVatExempt);
    }

    #[Computed]
    public function branches(): Collection
    {
        return Branch::query()->orderBy('code')->get();
    }

    public function save(): void
    {
        $isEditing = $this->quotation !== null;

        Gate::authorize($isEditing ? 'update' : 'create', $isEditing ? $this->quotation : Quotation::class);

        $user = Auth::user();

        $this->validate([
            'clientId' => ['required', 'exists:clients,id'],
            'branchId' => [Rule::requiredIf($user->branch_id === null), 'nullable', 'exists:branches,id'],
            'quoteDate' => ['required', 'date'],
            'validityDays' => ['required', 'integer', 'min:1'],
            'lineItems' => ['required', 'array', 'min:1'],
            'lineItems.*.description' => ['required', 'string'],
            'lineItems.*.unit_price_incl_vat' => ['required', 'numeric', 'min:0'],
            'lineItems.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        if ($isEditing) {
            $this->quotation->update([
                'client_id' => $this->clientId,
                'quote_date' => $this->quoteDate,
                'validity_days' => $this->validityDays,
                'is_vat_exempt' => $this->isVatExempt,
            ]);

            $quotation = $this->quotation;
            $quotation->lineItems()->delete();
        } else {
            $branch = Branch::findOrFail($user->branch_id ?? $this->branchId);

            $quotation = Quotation::create([
                'doc_number' => app(DocumentNumberService::class)->next($branch, 'QT'),
                'branch_id' => $branch->id,
                'client_id' => $this->clientId,
                'created_by' => $user->id,
                'validity_days' => $this->validityDays,
                'quote_date' => $this->quoteDate,
                'is_vat_exempt' => $this->isVatExempt,
                'status' => 'draft',
            ]);
        }

        foreach ($this->lineItems as $i => $line) {
            $quotation->lineItems()->create([
                'product_id' => $line['product_id'] ?? null,
                'item_no' => $i + 1,
                'model' => $line['model'] ?: null,
                'description' => $line['description'],
                'unit_price_incl_vat' => $line['unit_price_incl_vat'],
                'quantity' => $line['quantity'],
            ]);
        }

        $this->quotation = $quotation->fresh('lineItems');

        $this->dispatch('quotation-saved', quotationId: $quotation->id);
    }

    public function render()
    {
        return view('livewire.quotation-form');
    }
}
