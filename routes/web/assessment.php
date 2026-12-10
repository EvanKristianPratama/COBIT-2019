<?php

use App\Http\Controllers\Assessment\ActivityReportController;
use App\Http\Controllers\Assessment\AssessmentConfirmationController;
use App\Http\Controllers\Assessment\AssessmentEvalController;
use App\Http\Controllers\Assessment\AssessmentListController;
use App\Http\Controllers\Assessment\AssessmentReportController;
use App\Http\Controllers\Assessment\AssessmentResultController;
use App\Http\Controllers\Assessment\AssessmentScopeController;
use App\Http\Controllers\Assessment\AssessmentSummaryController;
use App\Http\Controllers\Assessment\EvidenceController;
use App\Http\Controllers\Assessment\GamoExcelExportController;
use App\Http\Controllers\Assessment\MasterEvidenceController;
use App\Http\Controllers\Assessment\MasterEvidenceDictionaryController;
use App\Http\Controllers\Assessment\SelfAssessmentAssignmentController;
use App\Http\Controllers\Assessment\SelfAssessmentController;
use App\Http\Controllers\Assessment\SelfAssessmentReviewController;
use App\Http\Controllers\Assessment\TargetMaturityController;
use Illuminate\Support\Facades\Route;

// Assessment Results & Reports (accessible by Auditee result-only, self-assessment, or full assessment viewers)
Route::middleware(['auth', 'permission:assessments.result.view|assessments.view|assessments.self-assess'])->group(function () {
    Route::get('/assessment', [AssessmentListController::class, 'index'])
        ->name('assessment.index');
    Route::get('/assessment/list', [AssessmentListController::class, 'index'])
        ->name('assessment.list');
});

Route::middleware(['auth', 'permission:assessments.result.view|assessments.view'])->group(function () {

    Route::get('/assessment/report-all', [AssessmentReportController::class, 'index'])
        ->name('assessment.report.all');
    Route::post('/assessment/report-all/pdf', [AssessmentReportController::class, 'exportPdf'])
        ->name('assessment.report.all-pdf');
    Route::get('/assessment/report-spiderweb', [AssessmentReportController::class, 'spiderweb'])
        ->name('assessment.report.spiderweb');

    Route::get('/assessment/{evalId}/report', [AssessmentReportController::class, 'show'])
        ->name('assessment.report');
    Route::get('/assessment/{evalId}/result', [AssessmentResultController::class, 'show'])
        ->name('assessment.result');
    Route::get('/assessment/{evalId}/summary', [AssessmentSummaryController::class, 'getNote'])
        ->name('assessment.note');
    Route::get('/assessment/{evalId}/summary/{objectiveId?}', [AssessmentSummaryController::class, 'summary'])
        ->name('assessment.summary');
    Route::get('/assessment/{evalId}/summary-pdf/{objectiveId?}', [AssessmentSummaryController::class, 'summaryPdf'])
        ->name('assessment.summary-pdf');
    Route::get('/assessment/{evalId}/summary-json/{objectiveId?}', [AssessmentSummaryController::class, 'summaryJson'])
        ->name('assessment.summary-json');
    Route::get('/assessment/{evalId}/summary-detail-pdf/{objectiveId?}', [AssessmentSummaryController::class, 'summaryDetailPdf'])
        ->name('assessment.summary-detail-pdf');
    Route::get('/assessment/{evalId}/report-activity/{objectiveId}', [ActivityReportController::class, 'show'])
        ->name('assessment.report-activity');
    Route::get('/assessment/{evalId}/gamo/excel', GamoExcelExportController::class)
        ->name('assessment.gamo.excel');
    Route::get('/assessment/{evalId}/report-activity-pdf/{objectiveId}', [ActivityReportController::class, 'downloadPdf'])
        ->name('assessment.report-activity-pdf');
    Route::get('/assessment/{evalId}/score', [AssessmentEvalController::class, 'getMaturityScore'])
        ->name('assessment.score');
});

// Assessment Self-Assignment & Review routes (Assessor & Admin) — placed before {evalId} wildcard
Route::middleware(['auth', 'approved.user', 'role_or_permission:admin|assessments.input'])->group(function () {
    Route::get('/assessment/assignments', [SelfAssessmentAssignmentController::class, 'index'])
        ->name('assessment.assignments.index');
    Route::get('/assessment/assignments/context', [SelfAssessmentAssignmentController::class, 'context'])
        ->name('assessment.assignments.context');
    Route::post('/assessment/assignments', [SelfAssessmentAssignmentController::class, 'store'])
        ->name('assessment.assignments.store');
    Route::post('/assessment/assignments/gamo', [SelfAssessmentAssignmentController::class, 'syncGamo'])
        ->name('assessment.assignments.sync-gamo');
    Route::put('/assessment/assignments/{assignment}', [SelfAssessmentAssignmentController::class, 'update'])
        ->name('assessment.assignments.update');
    Route::delete('/assessment/assignments/{assignment}', [SelfAssessmentAssignmentController::class, 'destroy'])
        ->name('assessment.assignments.destroy');

    Route::get('/assessment/{evalId}/self-assessment/review', [SelfAssessmentReviewController::class, 'show'])
        ->name('assessment.self-assessment.review');
    Route::post('/assessment/{evalId}/self-assessment/review/adopt', [SelfAssessmentReviewController::class, 'adopt'])
        ->name('assessment.self-assessment.adopt');
});

// Auditee Self-Assessment Workspace routes
Route::middleware(['auth', 'approved.user', 'role_or_permission:admin|assessments.self-assess|assessments.input'])->group(function () {
    Route::get('/assessment/{evalId}/self-assessment', [SelfAssessmentController::class, 'show'])
        ->name('assessment.self-assessment.show');
    Route::get('/assessment/{evalId}/self-assessment/load', [SelfAssessmentController::class, 'load'])
        ->name('assessment.self-assessment.load');
    Route::post('/assessment/{evalId}/self-assessment/save', [SelfAssessmentController::class, 'save'])
        ->name('assessment.self-assessment.save');
    Route::post('/assessment/{evalId}/self-assessment/submit', [SelfAssessmentController::class, 'submit'])
        ->name('assessment.self-assessment.submit');
    Route::post('/assessment/{evalId}/self-assessment/evidence', [SelfAssessmentController::class, 'storeEvidence'])
        ->name('assessment.self-assessment.evidence.store');
    Route::put('/assessment/{evalId}/self-assessment/evidence/{evidenceId}', [SelfAssessmentController::class, 'updateEvidence'])
        ->whereNumber('evidenceId')
        ->name('assessment.self-assessment.evidence.update');
    Route::post('/assessment/{evalId}/evidence/suggest-gamo', [EvidenceController::class, 'suggestGamo'])
        ->name('assessment.evidence.suggest-gamo');

    // Auditee Assessment Confirmation (Handshake) routes
    Route::get('/assessment/{evalId}/confirmation', [AssessmentConfirmationController::class, 'show'])
        ->name('assessment.confirmation.show');
    Route::get('/assessment/{evalId}/confirmation/load', [AssessmentConfirmationController::class, 'load'])
        ->name('assessment.confirmation.load');
    Route::post('/assessment/{evalId}/confirmation/confirm', [AssessmentConfirmationController::class, 'confirm'])
        ->name('assessment.confirmation.confirm');
    Route::post('/assessment/{evalId}/confirmation/confirm-all', [AssessmentConfirmationController::class, 'confirmAll'])
        ->name('assessment.confirmation.confirm-all');
    Route::post('/assessment/{evalId}/confirmation/object', [AssessmentConfirmationController::class, 'object'])
        ->name('assessment.confirmation.object');
});

// Master Evidence / Evidence Company read & contributor routes
Route::middleware(['auth', 'permission:assessments.view|assessments.self-assess'])->group(function () {
    Route::get('/master-evidence', [MasterEvidenceController::class, 'index'])
        ->name('master-evidence.index');
    Route::get('/master-evidence/dictionary', [MasterEvidenceDictionaryController::class, 'index'])
        ->name('master-evidence.dictionary');
});

Route::middleware(['auth', 'approved.user', 'role_or_permission:admin|assessments.input|assessments.self-assess'])->group(function () {
    Route::post('/master-evidence', [MasterEvidenceController::class, 'store'])
        ->name('master-evidence.store');
    Route::post('/master-evidence/suggest-gamo', [MasterEvidenceController::class, 'suggestGamo'])
        ->name('master-evidence.suggest-gamo');
    Route::put('/master-evidence/{evidenceId}', [MasterEvidenceController::class, 'update'])
        ->whereNumber('evidenceId')
        ->name('master-evidence.update');
    Route::delete('/master-evidence/{evidenceId}', [MasterEvidenceController::class, 'destroy'])
        ->whereNumber('evidenceId')
        ->name('master-evidence.destroy');
});

// Assessment Detail & Target Maturity read routes
Route::middleware(['auth', 'permission:assessments.view'])->group(function () {
    Route::resource('assessment/target-maturity', TargetMaturityController::class)
        ->only(['index']);

    Route::get('/assessment/{evalId}', [AssessmentEvalController::class, 'showAssessment'])
        ->name('assessment.show');
    Route::get('/assessment/{evalId}/load', [AssessmentEvalController::class, 'load'])
        ->name('assessment.load');
    Route::get('/assessment/{evalId}/evidence', [EvidenceController::class, 'index'])
        ->name('assessment.evidence.index');
    Route::get('/assessment/{evalId}/evidence/previous', [EvidenceController::class, 'previous'])
        ->name('assessment.evidence.previous');
});

// Assessment Write / Mutation routes
Route::middleware(['auth', 'permission:assessments.input'])->group(function () {

    Route::resource('assessment/target-maturity', TargetMaturityController::class)
        ->only(['store', 'destroy']);

    Route::post('/assessment/create', [AssessmentEvalController::class, 'createAssessment'])
        ->name('assessment.create');
    Route::post('/assessment/{evalId}/duplicate', [AssessmentEvalController::class, 'duplicate'])
        ->name('assessment.duplicate');
    Route::post('/assessment/{evalId}/update-scope', [AssessmentScopeController::class, 'update'])
        ->name('assessment.update-scope');
    Route::delete('/assessment/delete-scope', [AssessmentScopeController::class, 'destroy'])
        ->name('assessment.delete-scope');
    Route::post('/assessment/{evalId}/save', [AssessmentEvalController::class, 'save'])
        ->name('assessment.save');
    Route::delete('/assessment/{evalId}', [AssessmentEvalController::class, 'delete'])
        ->name('assessment.delete');
    Route::post('/assessment/{evalId}/finish', [AssessmentEvalController::class, 'finish'])
        ->name('assessment.finish');
    Route::post('/assessment/{evalId}/unlock', [AssessmentEvalController::class, 'unlock'])
        ->name('assessment.unlock');
    Route::post('/assessment/{evalId}/evidence', [EvidenceController::class, 'store'])
        ->name('assessment.evidence.store');
    Route::put('/assessment/evidence/{evidenceId}', [EvidenceController::class, 'update'])
        ->name('assessment.evidence.update');
    Route::post('/assessment/{evalId}/summary/save-note', [AssessmentSummaryController::class, 'saveNote'])
        ->name('assessment.summary.save-note');
});
