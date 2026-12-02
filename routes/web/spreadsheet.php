<?php

use App\Http\Controllers\Spreadsheet\SpreadsheetController;
use Illuminate\Support\Facades\Route;

Route::prefix('spreadsheet')
    ->middleware(['auth', 'approved.user', 'permission:spreadsheet.use'])
    ->name('spreadsheet.')
    ->group(function () {
        Route::get('/', [SpreadsheetController::class, 'index'])->name('index');
        Route::get('/create', [SpreadsheetController::class, 'create'])->name('create');
        Route::post('/', [SpreadsheetController::class, 'store'])->name('store');
        Route::post('/import', [SpreadsheetController::class, 'import'])->name('import');
        Route::get('/{id}', [SpreadsheetController::class, 'show'])->name('show');
        Route::get('/{id}/export', [SpreadsheetController::class, 'export'])->name('export');
        Route::post('/{id}/save', [SpreadsheetController::class, 'saveData'])->name('save');
        Route::put('/{id}', [SpreadsheetController::class, 'update'])->name('update');
        Route::delete('/{id}', [SpreadsheetController::class, 'destroy'])->name('destroy');
    });
