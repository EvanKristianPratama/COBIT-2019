<?php

use App\Http\Controllers\Cobit4\GoalMappingController as Cobit4GoalMappingController;
use App\Http\Controllers\Cobit4\ProcessController as Cobit4ProcessController;
use App\Http\Controllers\Cobit5\DocumentController as Cobit5DocumentController;
use App\Http\Controllers\Cobit5\GoalMappingController as Cobit5GoalMappingController;
use App\Http\Controllers\Cobit5\WorkProductController as Cobit5WorkProductController;
use App\Http\Controllers\cobit2019\Cobit4Cobit5MappingController;
use App\Http\Controllers\cobit2019\CobitApiController;
use App\Http\Controllers\cobit2019\EvidenceReferenceController;
use App\Http\Controllers\cobit2019\FocusAreaController;
use App\Http\Controllers\cobit2019\GamoController;
use App\Http\Controllers\cobit2019\GoalCascadeController;
use App\Http\Controllers\cobit2019\InfoflowController;
use App\Http\Controllers\cobit2019\MasterEvidenceQueryController;
use App\Http\Controllers\cobit2019\MstObjectiveController;
use App\Http\Controllers\cobit2019\ObjectiveContentController;
use App\Http\Controllers\cobit2019\ObjectiveGoalController;
use App\Http\Controllers\cobit2019\PracticeController;
use Illuminate\Support\Facades\Route;

// Public read-only COBIT Component API routes
Route::get('/api/cobit/roles-matrix', [CobitApiController::class, 'getRolesMatrix'])->name('cobit.roles-matrix');
Route::get('/api/cobit/gamo-infoflow', [CobitApiController::class, 'getGamoInfoflow'])->name('cobit.gamo-infoflow');
Route::get('/api/cobit/components', [CobitApiController::class, 'getComponentsList'])->name('cobit.components.list');
Route::get('/api/cobit/components/{component}', [CobitApiController::class, 'getComponentApi'])->name('cobit.components.show');

Route::get('/api/cobit/overview', [CobitApiController::class, 'getOverviewApi'])->name('cobit.api.overview');
Route::get('/api/cobit/goals', [CobitApiController::class, 'getGoalsApi'])->name('cobit.api.goals');
Route::get('/api/cobit/domains', [CobitApiController::class, 'getDomainsApi'])->name('cobit.api.domains');
Route::get('/api/cobit/practices', [CobitApiController::class, 'getPracticesApi'])->name('cobit.api.practices');
Route::get('/api/cobit/processes', [CobitApiController::class, 'getPracticesApi'])->name('cobit.api.processes');
Route::get('/api/cobit/organizational', [CobitApiController::class, 'getOrganizationalApi'])->name('cobit.api.organizational');
Route::get('/api/cobit/infoflows', [CobitApiController::class, 'getInfoflowsApi'])->name('cobit.api.infoflows');
Route::get('/api/cobit/information-flows', [CobitApiController::class, 'getInfoflowsApi'])->name('cobit.api.information-flows');
Route::get('/api/cobit/policies', [CobitApiController::class, 'getPoliciesApi'])->name('cobit.api.policies');
Route::get('/api/cobit/skills', [CobitApiController::class, 'getSkillsApi'])->name('cobit.api.skills');
Route::get('/api/cobit/culture', [CobitApiController::class, 'getCultureApi'])->name('cobit.api.culture');
Route::get('/api/cobit/services', [CobitApiController::class, 'getServicesApi'])->name('cobit.api.services');

Route::get('/api/cobit/focus-areas', [FocusAreaController::class, 'apiList'])->name('cobit.api.focus-areas');
Route::get('/api/cobit/focus-areas/{id}', [FocusAreaController::class, 'apiShow'])->name('cobit.api.focus-areas.show');

// Read-only COBIT Component & Governance System Library routes
Route::middleware(['auth', 'permission:cobit.view'])->group(function () {
    Route::get('/objectives', [MstObjectiveController::class, 'index']);

    Route::get('/objectives/mapping/cobit4-to-cobit5', [Cobit4Cobit5MappingController::class, 'index'])
        ->name('cobit4.cobit5-mapping');
    Route::get('/objectives/mapping/cobit5-to-cobit4', [Cobit4Cobit5MappingController::class, 'reverse'])
        ->name('cobit5.cobit4-mapping');

    Route::get('/objectives/cobit4/goal-mapping', [Cobit4GoalMappingController::class, 'index'])
        ->name('cobit4.goal-mapping');
    Route::get('/objectives/cobit2019/goal-cascade', [GoalCascadeController::class, 'index'])
        ->name('cobit2019.goal-cascade');
    Route::get('/objectives/cobit5/goal-mapping', [Cobit5GoalMappingController::class, 'index'])
        ->name('cobit5.goal-mapping');

    Route::get('/objectives/master/evidence', MasterEvidenceQueryController::class)
        ->name('cobit_component.master-evidence.query');
    Route::get('/objectives/master/evidence/tracking', [MasterEvidenceQueryController::class, 'tracking'])
        ->name('cobit_component.master-evidence.tracking');
    Route::get('/objectives/overview/gamo', [EvidenceReferenceController::class, 'index'])
        ->name('cobit_component.helicopter');

    Route::get('/objectives/cobit4/component-data', [Cobit4ProcessController::class, 'getCobit4ComponentData'])
        ->name('cobit4.component-data');
    Route::get('/objectives/practices-list', [PracticeController::class, 'getPracticesList'])
        ->name('cobit_component.practices-list');

    Route::get('objectives/{id}', [MstObjectiveController::class, 'show'])->name('cobit_component.show');

    Route::get('/objectives/analysis/gamo', [GamoController::class, 'gamoAnalysis'])
        ->name('cobit_component.gamoanalysis');
    Route::get('/objectives/evolution/gamo', [GamoController::class, 'gamoEvolution'])
        ->name('cobit.evolution');
    Route::get('/objectives/component/{component}', [MstObjectiveController::class, 'byComponent'])
        ->name('cobit_component.bycomponent');

    Route::get('/focus-areas', [FocusAreaController::class, 'index'])->name('focus-areas.index');
    Route::get('/focus-areas/{id}', [FocusAreaController::class, 'show'])->name('focus-areas.show');
});

// Mutating COBIT Component routes (strictly blocked for read-only users)
Route::middleware(['auth', 'permission:design-factors.input'])->group(function () {
    Route::post('/objectives/cobit4/create', [Cobit4ProcessController::class, 'createCobit4Process'])
        ->name('cobit4.create');
    Route::post('/objectives/cobit4/save', [Cobit4ProcessController::class, 'saveCobit4Data'])
        ->name('cobit4.save');
    Route::post('/objectives/cobit4/reset', [Cobit4ProcessController::class, 'resetCobit4Data'])
        ->name('cobit4.reset');
    Route::delete('/objectives/cobit4/{code}', [Cobit4ProcessController::class, 'deleteCobit4Process'])
        ->name('cobit4.destroy');

    Route::put('/objectives/cobit5/{objectiveId}/document', [Cobit5DocumentController::class, 'overview'])
        ->middleware('permission:cobit.view')->name('cobit5.document.update');
    Route::put('/objectives/cobit5/{objectiveId}/information-flow', [Cobit5DocumentController::class, 'flow'])
        ->middleware('permission:cobit.view')->name('cobit5.flow.update');
    Route::post('/objectives/cobit5/{objectiveId}/work-products', [Cobit5WorkProductController::class, 'save'])
        ->middleware('permission:cobit.view')->name('cobit5.work-products.save');

    Route::post('/objectives/evidence-ref', [EvidenceReferenceController::class, 'store'])
        ->name('cobit_component.evidence-ref.store');
    Route::put('/objectives/evidence-ref/{referenceId}', [EvidenceReferenceController::class, 'update'])
        ->whereNumber('referenceId')->name('cobit_component.evidence-ref.update');

    Route::put('/objectives/evolution', [GamoController::class, 'saveEvolution'])
        ->name('cobit.evolution.save');

    Route::post('/focus-areas', [FocusAreaController::class, 'store'])->name('focus-areas.store');
    Route::put('/focus-areas/{id}', [FocusAreaController::class, 'update'])->name('focus-areas.update');
    Route::delete('/focus-areas/{id}', [FocusAreaController::class, 'destroy'])->name('focus-areas.destroy');
    Route::post('/focus-areas/{id}/objectives', [FocusAreaController::class, 'storeObjective'])->name('focus-areas.objectives.store');
    Route::post('/focus-areas/{id}/generate-cobit5', [FocusAreaController::class, 'generateCobit5'])->name('focus-areas.generate-cobit5');
    Route::post('/focus-areas/{id}/generate-cobit4', [FocusAreaController::class, 'generateCobit4'])->name('focus-areas.generate-cobit4');
    Route::put('/focus-areas/{id}/objectives/{objectiveId}', [FocusAreaController::class, 'updateObjective'])
        ->name('focus-areas.objectives.update');
    Route::delete('/focus-areas/{id}/objectives/{objectiveId}', [FocusAreaController::class, 'destroyObjective'])
        ->name('focus-areas.objectives.destroy');

    Route::post('/objectives/infoflow-input', [InfoflowController::class, 'createInfoflowInput'])
        ->name('cobit_component.infoflow-input.store');
    Route::put('/objectives/infoflow-input/{inputId}', [InfoflowController::class, 'updateInfoflowInput'])
        ->name('cobit_component.infoflow-input.update');
    Route::delete('/objectives/infoflow-input/{inputId}', [InfoflowController::class, 'deleteInfoflowInput'])
        ->name('cobit_component.infoflow-input.destroy');
    Route::post('/objectives/infoflow-output', [InfoflowController::class, 'createInfoflowOutput'])
        ->name('cobit_component.infoflow-output.store');
    Route::put('/objectives/infoflow-output/{outputId}', [InfoflowController::class, 'updateInfoflowOutput'])
        ->name('cobit_component.infoflow-output.update');
    Route::delete('/objectives/infoflow-output/{outputId}', [InfoflowController::class, 'deleteInfoflowOutput'])
        ->name('cobit_component.infoflow-output.destroy');
    Route::post('/objectives/policies', [ObjectiveContentController::class, 'createPolicy'])
        ->name('cobit_component.policies.store');
    Route::put('/objectives/policies/{policyId}', [ObjectiveContentController::class, 'updatePolicy'])
        ->name('cobit_component.policies.update');
    Route::delete('/objectives/policies/{policyId}', [ObjectiveContentController::class, 'destroyPolicy'])
        ->name('cobit_component.policies.destroy');
    Route::put('/objectives/entergoals/{entergoalsId}', [ObjectiveGoalController::class, 'updateEnterGoal'])
        ->name('cobit_component.entergoals.update');
    Route::put('/objectives/entergoals-metrics/{metricId}', [ObjectiveGoalController::class, 'updateEnterGoalMetric'])
        ->name('cobit_component.entergoals.metrics.update');
    Route::put('/objectives/aligngoals/{aligngoalsId}', [ObjectiveGoalController::class, 'updateAlignGoal'])
        ->name('cobit_component.aligngoals.update');
    Route::put('/objectives/aligngoals-metrics/{metricId}', [ObjectiveGoalController::class, 'updateAlignGoalMetric'])
        ->name('cobit_component.aligngoals.metrics.update');
    Route::post('/objectives/practices', [PracticeController::class, 'createPractice'])
        ->name('cobit_component.practices.store');
    Route::put('/objectives/practices/{practiceId}', [PracticeController::class, 'updatePractice'])
        ->name('cobit_component.practices.update');
    Route::delete('/objectives/practices/{practiceId}', [PracticeController::class, 'destroyPractice'])
        ->name('cobit_component.practices.destroy');
    Route::post('/objectives/practices/{practiceId}/metrics', [PracticeController::class, 'createPracticeMetric'])
        ->name('cobit_component.practices.metrics.store');
    Route::put('/objectives/practices/metrics/{metricId}', [PracticeController::class, 'updatePracticeMetric'])
        ->name('cobit_component.practices.metrics.update');
    Route::delete('/objectives/practices/metrics/{metricId}', [PracticeController::class, 'destroyPracticeMetric'])
        ->name('cobit_component.practices.metrics.destroy');
    Route::put('/objectives/practices/{practiceId}/roles/{roleId}', [PracticeController::class, 'updatePracticeRole'])
        ->name('cobit_component.practices.roles.update');
    Route::delete('/objectives/{objectiveId}/roles/{roleId}', [PracticeController::class, 'destroyObjectiveRole'])
        ->name('cobit_component.objectives.roles.destroy');
    Route::put('/objectives/roles/{roleId}', [PracticeController::class, 'updateMasterRole'])
        ->name('cobit_component.master_roles.update');
    Route::post('/objectives/activities', [PracticeController::class, 'createActivity'])
        ->name('cobit_component.activities.store');
    Route::put('/objectives/activities/{activityId}', [PracticeController::class, 'updateActivity'])
        ->name('cobit_component.activities.update');
    Route::delete('/objectives/activities/{activityId}', [PracticeController::class, 'destroyActivity'])
        ->name('cobit_component.activities.destroy');
    Route::post('/objectives/policies/{policyId}/guidance', [ObjectiveContentController::class, 'createPolicyGuidance'])
        ->name('cobit_component.policies.guidance.store');
    Route::post('/objectives/skills', [ObjectiveContentController::class, 'createSkill'])
        ->name('cobit_component.skills.store');
    Route::put('/objectives/skills/{skillId}', [ObjectiveContentController::class, 'updateSkill'])
        ->name('cobit_component.skills.update');
    Route::delete('/objectives/skills/{skillId}', [ObjectiveContentController::class, 'destroySkill'])
        ->name('cobit_component.skills.destroy');
    Route::post('/objectives/skills/{skillId}/guidance', [ObjectiveContentController::class, 'createSkillGuidance'])
        ->name('cobit_component.skills.guidance.store');
    Route::post('/objectives/key-culture', [ObjectiveContentController::class, 'createKeyCulture'])
        ->name('cobit_component.key-culture.store');
    Route::put('/objectives/key-culture/{keyCultureId}', [ObjectiveContentController::class, 'updateKeyCulture'])
        ->name('cobit_component.key-culture.update');
    Route::post('/objectives/key-culture/{keyCultureId}/guidance', [ObjectiveContentController::class, 'createKeyCultureGuidance'])
        ->name('cobit_component.key-culture.guidance.store');
    Route::post('/objectives/sia', [ObjectiveContentController::class, 'createSia'])
        ->name('cobit_component.sia.store');
    Route::put('/objectives/sia/{siaId}', [ObjectiveContentController::class, 'updateSia'])
        ->name('cobit_component.sia.update');
    Route::put('/objectives/guidance/{guidanceId}', [ObjectiveContentController::class, 'updateGuidance'])
        ->name('cobit_component.guidance.update');
    Route::delete('/objectives/guidance/{guidanceId}', [ObjectiveContentController::class, 'destroyGuidance'])
        ->name('cobit_component.guidance.destroy');
});
