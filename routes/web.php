<?php

use App\Http\Controllers\ClientController;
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
});
