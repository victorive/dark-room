<?php

use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\StudioController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Landing')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::middleware('member')->group(function () {
        Route::get('dashboard', StudioController::class)->name('dashboard');

        Route::post('quotes', QuoteController::class)->middleware('throttle:120,1')->name('quotes.store');
        // Pixelforge allows 60 requests/minute for the whole account; keep any one user well below it,
        // with a daily cap so one account cannot drain the shared provider quota.
        Route::post('generations', [GenerationController::class, 'store'])->middleware('throttle:generations')->name('generations.store');

        Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
        Route::post('billing/top-ups', [BillingController::class, 'topUp'])->middleware('throttle:20,1')->name('billing.top-ups.store');
    });

    Route::middleware('can:accessAdmin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('report', ReportController::class)->name('report');
        Route::get('report.csv', ReportExportController::class)->name('report.export');
        Route::get('operations', [OperationsController::class, 'show'])->name('operations');
        Route::post('operations/ledger-verifications', [OperationsController::class, 'verifyLedger'])
            ->middleware('throttle:6,1')
            ->name('operations.verify-ledger');
    });
});

require __DIR__.'/settings.php';
