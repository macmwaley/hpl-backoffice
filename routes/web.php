<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\QuotationController;
use App\Models\Quotation;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// M2 Spec §4. Guarded by 'auth' — note there's no login route yet (Breeze/
// M1 auth scaffolding hasn't been installed), so an actual unauthenticated
// browser visit will currently throw a "Route [login] not defined" error
// rather than redirecting cleanly. Feature tests use actingAs() and aren't
// affected; flagged as a known M1 dependency gap, not fixed here.
Route::middleware('auth')->group(function () {
    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');

    // Page-hosting routes only — QuotationForm (Livewire) handles its own
    // authorization/persistence.
    Route::get('/quotations/create', fn () => view('quotations.create'))->name('quotations.create');
    Route::get('/quotations/{quotation}/edit', fn (Quotation $quotation) => view('quotations.edit', compact('quotation')))
        ->name('quotations.edit');

    // M2 Spec step 5: status-transition endpoints. No index() — not part of
    // this step's scope.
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
});
