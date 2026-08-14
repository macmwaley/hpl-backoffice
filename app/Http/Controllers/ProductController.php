<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Product Catalogue Management — the one real gap the cross-cutting QA
 * sweep found: ProductPolicy existed fully, with no controller/route/view
 * ever built on top of it.
 *
 * Single, central catalogue, not branch-scoped — ProductPolicy::view()/
 * viewAny() are true for every role, so all five roles reach index()/
 * search; create()/update()/delete() are Director/IT Officer (via
 * Gate::before) and Branch Manager only, matching the confirmed "any
 * Branch Manager can edit any product" decision (no per-branch check in
 * the policy).
 *
 * Deactivation is never a hard delete — Quotation/Pro Forma/Delivery Note
 * line items reference products by a nullable, nullOnDelete FK, so an
 * actual row delete would silently blank out already-issued documents'
 * line items. Same active-boolean-toggle pattern as UserController's
 * deactivate()/reactivate(): index() lists every product regardless of
 * active status (with a badge), never filters inactive ones out of view,
 * or reactivate() would have nothing to find.
 */
class ProductController extends Controller
{
    /**
     * Page-hosting only, same precedent as every other index() in this
     * app — App\Livewire\ProductsIndex owns the live search.
     */
    public function index(): View
    {
        return view('products.index');
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return view('products.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $product = Product::create([
            ...$this->validated($request),
            'source' => 'manual',
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('products.index')->with('success', "{$product->name} added to the catalogue.");
    }

    public function edit(Product $product): View
    {
        $this->authorize('update', $product);

        return view('products.edit', compact('product'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->authorize('update', $product);

        $product->update($this->validated($request));

        return redirect()->route('products.index')->with('success', "{$product->name} updated.");
    }

    public function deactivate(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $product->update(['active' => false]);

        return back()->with('success', "{$product->name} deactivated.");
    }

    public function reactivate(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product); // same rule as deactivation

        $product->update(['active' => true]);

        return back()->with('success', "{$product->name} reactivated.");
    }

    /**
     * @return array{name: string, brand: ?string, model: ?string, category: ?string, unit_price: string, is_service: bool}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        // An unchecked checkbox submits no field at all, not "false" — read
        // it directly rather than through validate()'s presence-based
        // 'sometimes' rule, which on update() would leave the *previous*
        // value in place instead of actually clearing it.
        $validated['is_service'] = $request->boolean('is_service');

        return $validated;
    }
}
