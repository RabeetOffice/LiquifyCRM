<?php

declare(strict_types=1);

use App\Modules\Mail\Http\Controllers\GoogleConnectController;
use Illuminate\Support\Facades\Route;

// Profile › Email › Connect Gmail (docs/GMAIL_PLAN.md): Google's sign-in and its way back.
Route::middleware(['auth', 'two-factor', 'throttle:20,1'])->prefix('mail/google')->name('mail.google.')->group(function (): void {
    Route::get('/connect', [GoogleConnectController::class, 'connect'])->name('connect');
    Route::get('/callback', [GoogleConnectController::class, 'callback'])->name('callback');
});
