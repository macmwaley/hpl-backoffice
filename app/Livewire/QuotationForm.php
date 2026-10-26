<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Services\DocumentNumberService;
use App\Support\DiscountCalculator;
use App\Support\VatCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * M2 Spec §3/§5 step 4: create/edit form, with live-computed (never
 * stored) VAT split per line and a running document total — the same
 * VatCalculator formula the PDF template will use in step 6. Status
 * transitions (send/accept/reject/void/convert) are step 5, not this
 * component; a saved Quotation always starts (or stays) 'draft' here.
 */
class QuotationForm extends Component
{
    use WithFileUploads;

    public ?Quotation $quotation = null;

    public ?string $clientId = null;

    public ?string $clientName = null;

    public ?string $careOf = null;

    public ?string $branchId = null;

    public string $quoteDate = '';

    public int $validityDays = 7;

    public bool $isVatExempt = false;

    public ?string $terms = null;

    /** @var list<array{product_id: ?string, product_search: string, model: ?string, description: string, image_path: ?string, unit_price_incl_vat: float, discount_type: ?string, discount_value: mixed, quantity: int}> */
    public array $lineItems = [];

    /** @var array<int, mixed> */
    public array $lineImages = [];

    /**
     * Form Fixes round 2, §2: the form's state exactly as of mount() —
     * compared against the CURRENT state to drive the disabled-until-dirty
     * Save button and the Cancel confirm prompt. Deliberately a snapshot
     * against the original page load, not Livewire's native $wire.dirty()
     * (which only tracks changes since the *last server round-trip*): this
     * form has a legitimate mid-edit round-trip (selecting a client via the
     * nested ClientPicker fires a listener, a real request/response cycle),
     * and $wire.dirty() alone would reset to "clean" right after that,
     * leaving Save disabled even though the form genuinely changed since
     * the page loaded. $wire.dirty() is still used as a supplementary
     * signal in the view, for the narrower case of very recent keystrokes
     * in a deferred (non-.live) field that haven't synced to the server yet
     * and so aren't reflected in this snapshot.
     *
     * @var array<string, mixed>
     */
    public array $originalSnapshot = [];

    public function mount(?Quotation $quotation = null): void
    {
        if ($quotation) {
            Gate::authorize('update', $quotation);

            $this->quotation = $quotation;
            $this->clientId = $quotation->client_id;
            $this->clientName = $quotation->client->name;
            $this->careOf = $quotation->care_of;
            $this->branchId = $quotation->branch_id;
            $this->quoteDate = $quotation->quote_date->toDateString();
            $this->validityDays = $quotation->validity_days;
            $this->isVatExempt = $quotation->is_vat_exempt;
            $this->terms = $quotation->terms;
            $this->lineItems = $quotation->lineItems->map(fn ($line) => [
                'product_id' => $line->product_id,
                'product_search' => '',
                'model' => $line->model,
                'description' => $line->description,
                'image_path' => $line->image_path,
                'unit_price_incl_vat' => (float) $line->unit_price_incl_vat,
                'discount_type' => $line->discount_type,
                'discount_value' => $line->discount_value !== null ? (float) $line->discount_value : null,
                'quantity' => $line->quantity,
            ])->all();
            $this->originalSnapshot = $this->currentSnapshot();

            return;
        }

        Gate::authorize('create', Quotation::class);

        $this->quoteDate = now()->toDateString();
        $this->branchId = Auth::user()->branch_id;
        $this->terms = $this->defaultTerms();
        $this->addLineItem();
        $this->originalSnapshot = $this->currentSnapshot();
    }

    /**
     * PDF & Branding Amendments §6: pre-filled once when a new Quotation
     * form loads, not recomputed on every change — after that it's whatever
     * the staff member ends up with after editing (e.g. added bank
     * transfer/RTGS details per client request), matching the "pre-fill
     * logic lives in the form, not the database" instruction.
     */
    private function defaultTerms(): string
    {
        $vatLine = $this->isVatExempt
            ? 'VAT Exempt — price excludes VAT'
            : 'Price Incl 16% VAT';

        return "{$vatLine}\nPayment: COD\nValidity - {$this->validityDays} days, subject to stock availability";
    }

    public function addLineItem(): void
    {
        $this->lineItems[] = [
            'product_id' => null,
            'product_search' => '',
            'model' => null,
            'description' => '',
            'image_path' => null,
            'unit_price_incl_vat' => 0,
            'discount_type' => null,
            'discount_value' => null,
            'quantity' => 1,
        ];
    }

    public function removeLineItem(int $index): void
    {
        unset($this->lineItems[$index], $this->lineImages[$index]);
        $this->lineItems = array_values($this->lineItems);
        $this->lineImages = array_values($this->lineImages);
    }

    public function removeLineImage(int $index): void
    {
        $this->lineImages[$index] = null;
        $this->lineItems[$index]['image_path'] = null;
    }

    #[On('client-selected')]
    public function onClientSelected(string $clientId): void
    {
        $client = Client::findOrFail($clientId);

        // mount() prefilled terms before exemption status was knowable (no
        // client chosen yet) — refresh it now that isVatExempt is about to
        // change, but only if it's still untouched. A staff member who's
        // already started editing terms (e.g. added RTGS details) must not
        // have that silently overwritten just because they picked a client.
        $stillDefault = $this->terms === $this->defaultTerms();

        $this->clientId = $client->id;
        $this->clientName = $client->name;
        $this->isVatExempt = $client->tax_exempt;

        if ($stillDefault) {
            $this->terms = $this->defaultTerms();
        }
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
        return collect($this->lineItems)->map(function (array $line) {
            $effectivePrice = $this->effectivePriceFor($line);

            return [
                ...$line,
                'effective_unit_price_incl_vat' => $effectivePrice,
                ...VatCalculator::forLine($effectivePrice, (int) ($line['quantity'] ?: 0), $this->isVatExempt),
            ];
        })->all();
    }

    #[Computed]
    public function totals(): array
    {
        $discountedLines = collect($this->lineItems)->map(fn (array $line) => [
            'unit_price_incl_vat' => $this->effectivePriceFor($line),
            'quantity' => $line['quantity'],
        ])->all();

        return VatCalculator::forDocument($discountedLines, $this->isVatExempt);
    }

    /**
     * Form Fixes & Discounts §3: discount is applied to the VAT-inclusive
     * unit price before VatCalculator ever sees it — see
     * DiscountCalculator's docblock. The empty-string check exists because
     * an HTML <select> bound to a nullable field submits '' for "None", not
     * null; both are treated as "no discount" here.
     */
    private function effectivePriceFor(array $line): float
    {
        $discountType = ($line['discount_type'] ?? '') !== '' ? $line['discount_type'] : null;
        $discountValue = $discountType !== null && $line['discount_value'] !== null && $line['discount_value'] !== ''
            ? (float) $line['discount_value']
            : null;

        return DiscountCalculator::applyToUnitPrice(
            (float) ($line['unit_price_incl_vat'] ?: 0),
            $discountType,
            $discountValue
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function currentSnapshot(): array
    {
        return [
            'clientId' => $this->clientId,
            'careOf' => $this->careOf,
            'branchId' => $this->branchId,
            'quoteDate' => $this->quoteDate,
            'validityDays' => $this->validityDays,
            'isVatExempt' => $this->isVatExempt,
            'terms' => $this->terms,
            'lineItems' => $this->lineItems,
        ];
    }

    #[Computed]
    public function isDirty(): bool
    {
        return $this->currentSnapshot() !== $this->originalSnapshot
            || collect($this->lineImages)->filter()->isNotEmpty();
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
            'careOf' => ['nullable', 'string', 'max:255'],
            'branchId' => [Rule::requiredIf($user->branch_id === null), 'nullable', 'exists:branches,id'],
            'quoteDate' => ['required', 'date'],
            'validityDays' => ['required', 'integer', 'min:1'],
            'terms' => ['nullable', 'string'],
            'lineItems' => ['required', 'array', 'min:1'],
            'lineItems.*.description' => ['required', 'string'],
            'lineItems.*.unit_price_incl_vat' => ['required', 'numeric', 'min:0'],
            'lineItems.*.discount_type' => ['nullable', Rule::in(['', 'percentage', 'fixed'])],
            // Percentage capped at 100 here at the form layer; DiscountCalculator
            // also floors it defensively, but this is where staff get told why.
            'lineItems.*.discount_value' => [
                'nullable',
                'numeric',
                'min:0',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value === null || $value === '') {
                        return;
                    }

                    preg_match('/^lineItems\.(\d+)\.discount_value$/', $attribute, $matches);
                    $type = $this->lineItems[(int) $matches[1]]['discount_type'] ?? null;

                    if ($type === 'percentage' && (float) $value > 100) {
                        $fail('A percentage discount cannot exceed 100%.');
                    }
                },
            ],
            'lineItems.*.quantity' => ['required', 'integer', 'min:1'],
            'lineImages.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);

        $previousImagePaths = $isEditing
            ? $this->quotation->lineItems->pluck('image_path')->filter()->all()
            : [];

        if ($isEditing) {
            $this->quotation->update([
                'client_id' => $this->clientId,
                'care_of' => $this->careOf,
                'quote_date' => $this->quoteDate,
                'validity_days' => $this->validityDays,
                'is_vat_exempt' => $this->isVatExempt,
                'terms' => $this->terms,
            ]);

            $quotation = $this->quotation;
            $quotation->lineItems()->delete();
        } else {
            $branch = Branch::findOrFail($user->branch_id ?? $this->branchId);

            $quotation = Quotation::create([
                'doc_number' => app(DocumentNumberService::class)->next($branch, 'QT'),
                'branch_id' => $branch->id,
                'client_id' => $this->clientId,
                'care_of' => $this->careOf,
                'created_by' => $user->id,
                'validity_days' => $this->validityDays,
                'quote_date' => $this->quoteDate,
                'is_vat_exempt' => $this->isVatExempt,
                'terms' => $this->terms,
                'status' => 'draft',
            ]);
        }

        foreach ($this->lineItems as $i => $line) {
            $discountType = ($line['discount_type'] ?? '') !== '' ? $line['discount_type'] : null;
            $imagePath = $line['image_path'] ?? null;

            if (! empty($this->lineImages[$i])) {
                $imagePath = $this->lineImages[$i]->store('quote-images', 'public');
            }

            $quotation->lineItems()->create([
                'product_id' => $line['product_id'] ?? null,
                'item_no' => $i + 1,
                'model' => $line['model'] ?: null,
                'description' => $line['description'],
                'image_path' => $imagePath,
                'unit_price_incl_vat' => $line['unit_price_incl_vat'],
                'discount_type' => $discountType,
                'discount_value' => $discountType !== null && $line['discount_value'] !== '' ? $line['discount_value'] : null,
                'quantity' => $line['quantity'],
            ]);
        }

        $retainedImagePaths = $quotation->lineItems()->pluck('image_path')->filter()->all();
        Storage::disk('public')->delete(array_values(array_diff($previousImagePaths, $retainedImagePaths)));

        // Bug fix (Form Fixes round 2, §1): the dispatch('quotation-saved')
        // this replaced was never listened to anywhere in the codebase — a
        // successful save produced literally no visible feedback. Invisible
        // in create mode (the "Editing draft ..." text and button label
        // change *anyway* once $quotation flips from null to real), but in
        // edit mode nothing in the DOM changes at all, so a successful save
        // looked identical to a no-op. Redirecting to show() is unambiguous
        // confirmation, and matches every other action in this app
        // (send/accept/reject/void/convert all redirect to show() too).
        //
        // Save Alert round: session()->flash() survives this redirect (a
        // real HTTP round-trip even with navigate: true) and is picked up
        // by <x-flash-messages/> in the shared layout.
        session()->flash('success', "Quotation {$quotation->doc_number} saved successfully.");

        $this->redirect(route('quotations.show', $quotation), navigate: true);
    }

    public function render()
    {
        return view('livewire.quotation-form');
    }
}
