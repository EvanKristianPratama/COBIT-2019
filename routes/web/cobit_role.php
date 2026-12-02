<?php

use App\Http\Controllers\CobitRole\CobitRoleMatrixController;
use Illuminate\Support\Facades\Route;

// COBIT 2019 role matrix: Role → GAMO → Practice (RACI) → Activity
Route::middleware(['auth', 'permission:cobit.view|assessments.result.view'])->group(function () {
    Route::get('/cobit-roles', [CobitRoleMatrixController::class, 'index'])
        ->name('cobit-roles.index');
});
