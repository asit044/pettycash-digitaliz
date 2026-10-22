<?php

use App\Http\Controllers\ExportController;
use App\Http\Controllers\RequestFileController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Guests land on the login page; signed-in users are sent on to the dashboard.
Route::redirect('/', '/login');

Volt::route('dashboard', 'pages.dashboard')
    ->middleware('auth')
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Volt::route('requests', 'pages.requests.index')->name('requests.index');
    Volt::route('requests/create', 'pages.requests.create')
        ->middleware('can:create-requests')
        ->name('requests.create');
    Volt::route('requests/{id}', 'pages.requests.show')->name('requests.show');

    Volt::route('admin', 'pages.admin.index')
        ->middleware('can:review-requests')
        ->name('admin.index');
    Volt::route('finance', 'pages.finance.index')
        ->middleware('can:process-requests')
        ->name('finance.index');
    Volt::route('reports', 'pages.reports.index')
        ->middleware('can:view-any-requests')
        ->name('reports.index');
    Volt::route('head', 'pages.head.index')
        ->middleware('can:view-any-requests')
        ->name('head.index');
    Volt::route('settings', 'pages.settings.index')
        ->middleware('can:manage-settings')
        ->name('settings.index');
    Volt::route('settings/users', 'pages.settings.users')
        ->middleware('can:manage-settings')
        ->name('settings.users');

    Route::get('requests/{id}/download/{file}', RequestFileController::class)
        ->name('requests.files.download');
    Route::get('requests/{id}/view/{file}', [RequestFileController::class, 'show'])
        ->name('requests.files.view');

    Route::get('exports.csv', [ExportController::class, 'csv'])
        ->middleware('can:export-reports')
        ->name('exports.csv');

    Route::get('exports.pdf', [ExportController::class, 'pdf'])
        ->middleware('can:export-reports')
        ->name('exports.pdf');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

require __DIR__.'/auth.php';
