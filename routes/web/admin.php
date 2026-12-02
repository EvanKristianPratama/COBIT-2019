<?php

use App\Http\Controllers\Admin\AccessAdminController;
use App\Http\Controllers\Admin\AssessmentController as DesignAssessmentAdmin;
use App\Http\Controllers\Admin\DesignFactorAdminController;
use App\Http\Controllers\Admin\EvaluationAdminController as AdminAssessment;
use App\Http\Controllers\Admin\OrganizationAdminController;
use App\Http\Controllers\Admin\UserAdminController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->middleware(['auth', 'role:admin'])
    ->name('admin.')
    ->group(function () {
        // Dashboard (alias assessments.index)
        Route::get('dashboard', [AdminAssessment::class, 'index'])
            ->name('dashboard');
        Route::get('assessments', [AdminAssessment::class, 'index'])
            ->name('assessments.index');
        Route::put('assessments/visibility', [AdminAssessment::class, 'updateVisibility'])
            ->name('assessments.visibility');

        // Page users
        Route::get('users', [UserAdminController::class, 'index'])
            ->name('users.index');
        Route::post('users', [UserAdminController::class, 'store'])->name('users.store');
        Route::put('users/{id}', [UserAdminController::class, 'update'])->name('users.update');
        Route::put('users/{user}/deactivate', [UserAdminController::class, 'deactivate'])->name('users.deactivate');
        Route::put('users/{user}/activate', [UserAdminController::class, 'activate'])->name('users.activate');

        Route::get('organizations', [OrganizationAdminController::class, 'index'])
            ->name('organizations.index');
        Route::post('organizations', [OrganizationAdminController::class, 'store'])
            ->name('organizations.store');
        Route::put('organizations/{organization}', [OrganizationAdminController::class, 'update'])
            ->name('organizations.update');

        Route::get('access', [AccessAdminController::class, 'index'])
            ->name('access.index');
        Route::put('access/{accessProfile:access_profile_key}', [AccessAdminController::class, 'updateProfile'])
            ->name('access.update-profile');

        Route::get('design-factors', [DesignFactorAdminController::class, 'index'])
            ->name('design-factors.index');

        // CRUD Design Factor Assessment Codes
        Route::get('design-assessment-codes', [DesignAssessmentAdmin::class, 'index'])
            ->name('design-assessments.index');
        Route::post('design-assessment-codes', [DesignAssessmentAdmin::class, 'store'])
            ->name('design-assessments.store');
        Route::get('design-assessment-codes/{assessment_id}', [DesignAssessmentAdmin::class, 'show'])
            ->name('design-assessments.show');
        Route::post('design-assessment-codes/{assessment_id}/assign-user', [DesignAssessmentAdmin::class, 'assignUser'])
            ->name('design-assessments.assign-user');
        Route::delete('design-assessment-codes/{assessment_id}/assignments/{assignment_id}', [DesignAssessmentAdmin::class, 'revokeUser'])
            ->name('design-assessments.revoke-user');
        Route::delete('design-assessment-codes/{assessment_id}', [DesignAssessmentAdmin::class, 'destroy'])
            ->name('design-assessments.destroy');

        Route::get('design-assessment-requests', [DesignAssessmentAdmin::class, 'pendingRequests'])
            ->name('design-assessments.requests');
        Route::post('design-assessment-requests/{idx}/approve', [DesignAssessmentAdmin::class, 'approveRequest'])
            ->name('design-assessments.requests.approve');
    });

Route::get('/clear-semua', function () {
    Artisan::call('config:clear');
    Artisan::call('cache:clear');
    Artisan::call('view:clear');
    Artisan::call('route:clear');

    return 'Cache Berhasil Dibersihkan!';
})->middleware(['auth', 'role:admin']);
