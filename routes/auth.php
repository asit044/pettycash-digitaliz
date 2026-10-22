<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Internal app: accounts are created by an Admin in the Pengguna menu and
// passwords are reset there too, so the only guest page is the login.
Route::middleware('guest')->group(function () {
    Volt::route('login', 'pages.auth.login')
        ->name('login');
});
