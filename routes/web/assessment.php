<?php

use App\Http\Controllers\Assessment\ActivityReportController;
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
use App\Http\Controllers\Assessment\TargetMaturityController;
use Illuminate\Support\Facades\Route;

// Assessment Results & Reports (accessible by Auditee result-only or full assessment viewers)
Route::middleware(['auth', 'permission:assessments.result.view|assessments.view'])->group(function () {
    Route::get('/assessment', [AssessmentListController::class, 'index'])
        ->name('assessment.index');
    Route::get('/assessment/list', [AssessmentListController::class, 'index'])
        ->name('assessment.list');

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

// Assessment Detail, Evidence & Target Maturity read routes
Route::middleware(['auth', 'permission:assessments.view'])->group(function () {
    Route::get('/master-evidence', [MasterEvidenceController::class, 'index'])
        ->name('master-evidence.index');
    Route::get('/master-evidence/dictionary', [MasterEvidenceDictionaryController::class, 'index'])
        ->name('master-evidence.dictionary');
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
    Route::post('/master-evidence', [MasterEvidenceController::class, 'store'])
        ->name('master-evidence.store');
    Route::put('/master-evidence/{evidenceId}', [MasterEvidenceController::class, 'update'])
        ->whereNumber('evidenceId')
        ->name('master-evidence.update');
    Route::delete('/master-evidence/{evidenceId}', [MasterEvidenceController::class, 'destroy'])
        ->whereNumber('evidenceId')
        ->name('master-evidence.destroy');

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
