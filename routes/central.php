<?php

use App\Http\Controllers\Central\TaxonomyController;
use App\Profiles\Central\Http\DashboardController;
use Illuminate\Support\Facades\Route;

// Routes that exist ONLY in the central profile.
Route::middleware(['auth', 'account.active', 'password.changed'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    // Subjects and education levels that questions are filed under.
    Route::prefix('taxonomy')->middleware('can:taxonomy.manage')->group(function (): void {
        Route::get('/', [TaxonomyController::class, 'index'])->name('taxonomy.index');
        Route::post('/subjects', [TaxonomyController::class, 'storeSubject'])->name('taxonomy.subjects.store');
        Route::put('/subjects/{subject}', [TaxonomyController::class, 'updateSubject'])->name('taxonomy.subjects.update');
        Route::post('/subjects/{subject}/status', [TaxonomyController::class, 'subjectStatus'])->name('taxonomy.subjects.status');
        Route::post('/levels', [TaxonomyController::class, 'storeLevel'])->name('taxonomy.levels.store');
    });
});
