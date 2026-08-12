<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/**
 * Deliberately login-only. No registration, password reset, email
 * verification, or password confirmation — per PRD §4, only Director/IT
 * Officer create user accounts (no public signup), and those weren't
 * requested when Breeze was installed. Excluded, not overlooked; add back
 * if needed.
 */
Route::middleware('guest')->group(function () {
    Volt::route('login', 'pages.auth.login')
        ->name('login');
});
