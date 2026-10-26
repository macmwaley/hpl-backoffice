<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryNoteController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProformaInvoiceController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\UserController;
use App\Models\Quotation;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware('auth')->group(function () {
    // Role/branch_id are live here — see DashboardController.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');

    // Page-hosting only — Policy Spec §2 query-scoping, search, and filters
    // all live in App\Livewire\QuotationsIndex now (Quotations Index round).
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');

    // Page-hosting routes only — QuotationForm (Livewire) handles its own
    // authorization/persistence. /quotations/create must stay registered
    // before /quotations/{quotation} below, or the {quotation}
    // route-model-binding wildcard would swallow the literal "create" segment.
    Route::get('/quotations/create', fn () => view('quotations.create'))->name('quotations.create');
    Route::get('/quotations/{quotation}/edit', fn (Quotation $quotation) => view('quotations.edit', compact('quotation')))
        ->name('quotations.edit');

    // M2 Spec step 5: status-transition endpoints.
    Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
    Route::post('/quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
    Route::post('/quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');
    Route::post('/quotations/{quotation}/reject', [QuotationController::class, 'reject'])->name('quotations.reject');
    Route::post('/quotations/{quotation}/void', [QuotationController::class, 'void'])->name('quotations.void');

    // M2 Spec step 6.
    Route::get('/quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');

    // M2 Spec step 7 — the seam into M3. No Pro Forma show/pdf/status routes
    // here; this creates the record and hands off, nothing more.
    Route::post('/quotations/{quotation}/convert', [QuotationController::class, 'convert'])->name('quotations.convert');

    // Pro Forma lifecycle: view/print plus the status-transition endpoints
    // that complete it, mirroring the Quotation routes above exactly.
    // Page-hosting only — App\Livewire\ProformaInvoicesIndex handles its
    // own query-scoping/search/filters, same precedent as quotations.index.
    Route::get('/proforma-invoices', [ProformaInvoiceController::class, 'index'])->name('proforma-invoices.index');
    Route::get('/proforma-invoices/{proformaInvoice}', [ProformaInvoiceController::class, 'show'])->name('proforma-invoices.show');
    Route::post('/proforma-invoices/{proformaInvoice}/send', [ProformaInvoiceController::class, 'send'])->name('proforma-invoices.send');
    Route::post('/proforma-invoices/{proformaInvoice}/fulfilled', [ProformaInvoiceController::class, 'fulfilled'])->name('proforma-invoices.fulfilled');
    Route::post('/proforma-invoices/{proformaInvoice}/void', [ProformaInvoiceController::class, 'void'])->name('proforma-invoices.void');
    Route::get('/proforma-invoices/{proformaInvoice}/pdf', [ProformaInvoiceController::class, 'pdf'])->name('proforma-invoices.pdf');

    // User Management — the only way to create a staff account before this
    // was seeder/tinker. /users/create must stay registered before
    // /users/{user}/edit for the same reason as /quotations/create above.
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');

    // Delivery Note / Goods Issued — the last document type in the backlog.
    // /delivery-notes/create must stay registered before
    // /delivery-notes/{deliveryNote} for the same reason as
    // /quotations/create above.
    Route::get('/delivery-notes', [DeliveryNoteController::class, 'index'])->name('delivery-notes.index');
    Route::get('/delivery-notes/create', [DeliveryNoteController::class, 'create'])->name('delivery-notes.create');
    Route::get('/delivery-notes/{deliveryNote}', [DeliveryNoteController::class, 'show'])->name('delivery-notes.show');
    Route::post('/delivery-notes/{deliveryNote}/issued', [DeliveryNoteController::class, 'issued'])->name('delivery-notes.issued');
    Route::post('/delivery-notes/{deliveryNote}/void', [DeliveryNoteController::class, 'void'])->name('delivery-notes.void');
    Route::get('/delivery-notes/{deliveryNote}/pdf', [DeliveryNoteController::class, 'pdf'])->name('delivery-notes.pdf');

    // Product Catalogue Management — the one gap the cross-cutting QA
    // sweep found. /products/create must stay registered before
    // /products/{product}/edit for the same reason as /quotations/create
    // above.
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::post('/products/{product}/deactivate', [ProductController::class, 'deactivate'])->name('products.deactivate');
    Route::post('/products/{product}/reactivate', [ProductController::class, 'reactivate'])->name('products.reactivate');
});

require __DIR__.'/auth.php';
