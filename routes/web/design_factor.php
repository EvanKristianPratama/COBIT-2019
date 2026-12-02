<?php

use App\Http\Controllers\Cobit5\AssessmentScopeController as Cobit5ScopeController;
use App\Http\Controllers\cobit2019\DesignToolkitController;
use App\Http\Controllers\cobit2019\Df10Controller;
use App\Http\Controllers\cobit2019\Df2Controller;
use App\Http\Controllers\cobit2019\Df3Controller;
use App\Http\Controllers\cobit2019\Df4Controller;
use App\Http\Controllers\cobit2019\Df5Controller;
use App\Http\Controllers\cobit2019\Df6Controller;
use App\Http\Controllers\cobit2019\Df7Controller;
use App\Http\Controllers\cobit2019\Df8Controller;
use App\Http\Controllers\cobit2019\Df9Controller;
use App\Http\Controllers\cobit2019\DfController;
use App\Http\Controllers\cobit2019\RoadmapController;
use App\Http\Controllers\cobit2019\Step2Controller;
use App\Http\Controllers\cobit2019\Step3Controller;
use App\Http\Controllers\cobit2019\Step4Controller;
use App\Http\Controllers\cobit2019\TargetCapabilityController;
use Illuminate\Support\Facades\Route;

$designFactorControllers = [
    1 => [DfController::class, 'showDesignFactorForm'],
    2 => [Df2Controller::class, 'showDesignFactor2Form'],
    3 => [Df3Controller::class, 'showDesignFactor3Form'],
    4 => [Df4Controller::class, 'showDesignFactor4Form'],
    5 => [Df5Controller::class, 'showDesignFactor5Form'],
    6 => [Df6Controller::class, 'showDesignFactor6Form'],
    7 => [Df7Controller::class, 'showDesignFactor7Form'],
    8 => [Df8Controller::class, 'showDesignFactor8Form'],
    9 => [Df9Controller::class, 'showDesignFactor9Form'],
    10 => [Df10Controller::class, 'showDesignFactor10Form'],
];

// Read-only Design Factor & COBIT 5 Assessment Scope routes
Route::middleware(['auth', 'permission:design-factors.view'])->group(function () use ($designFactorControllers) {
    Route::get('/assessment/join', [DesignToolkitController::class, 'showJoinForm'])->name('assessment.join');
    Route::get('/design_factor/cobit_home', [DesignToolkitController::class, 'showJoinForm'])->name('cobit.home');
    Route::get('/design_factor/list', [DesignToolkitController::class, 'listDesignFactors'])->name('cobit.design-factors.index');
    Route::post('/design_factor/{assessment}/open', [DesignToolkitController::class, 'open'])->name('cobit.design-factors.open');

    Route::get('/design_factor/cobit5/scope', [Cobit5ScopeController::class, 'index'])->name('cobit5.scope.index');
    Route::get('/design_factor/cobit5/scope/export', [Cobit5ScopeController::class, 'export'])->name('cobit5.scope.export');

    Route::get('/design_factor/target-capability/{id?}', [TargetCapabilityController::class, 'edit'])
        ->name('target-capability.edit');

    Route::get('/step2', [Step2Controller::class, 'index'])
        ->name('step2.index')
        ->middleware('cobit.assessment.access:view');
    Route::get('/step3', [Step3Controller::class, 'index'])
        ->name('step3.index')
        ->middleware('cobit.assessment.access:view');
    Route::get('/step4', [Step4Controller::class, 'index'])
        ->name('step4.index')
        ->middleware('cobit.assessment.access:view');

    foreach ($designFactorControllers as $number => [$controller, $formMethod]) {
        Route::get("/df{$number}/form/{id}", [$controller, $formMethod])
            ->name("df{$number}.form")
            ->middleware(['cobit.assessment.access:view', "jabatan.df:{$number}"]);

        Route::get("/df{$number}/output/{id}", [$controller, 'showOutput'])
            ->name("df{$number}.output")
            ->middleware(['cobit.assessment.access:view', "jabatan.df:{$number}"]);
    }

    Route::get('/akses-df/toggle', function () {
        $current = session('jabatan_df_middleware_enabled', true);
        session(['jabatan_df_middleware_enabled' => ! $current]);

        return back();
    })->middleware('role:admin')->name('akses-df.toggle');
});

// Mutating Design Factor routes
Route::middleware(['auth', 'permission:design-factors.input'])->group(function () use ($designFactorControllers) {
    Route::post('/assessment/join', [DesignToolkitController::class, 'join'])->name('assessment.join.store');
    Route::post('/assessment/request', [DesignToolkitController::class, 'requestAssessment'])->name('assessment.request');
    Route::delete('/design_factor/{assessment}', [DesignToolkitController::class, 'destroy'])->name('cobit.design-factors.destroy');

    Route::post('/design_factor/cobit5/scope/save', [Cobit5ScopeController::class, 'save'])->name('cobit5.scope.save');
    Route::post('/design_factor/cobit5/scope/reset', [Cobit5ScopeController::class, 'reset'])->name('cobit5.scope.reset');

    Route::post('/design_factor/target-capability/save', [TargetCapabilityController::class, 'save'])->name('target-capability.save');
    Route::post('target-capability/add-year', [TargetCapabilityController::class, 'addYear'])->name('target-capability.addYear');

    Route::post('/step2/store', [Step2Controller::class, 'storeStep2'])
        ->name('step2.store')
        ->middleware('cobit.assessment.access:input');
    Route::post('/step3/store', [Step3Controller::class, 'store'])
        ->name('step3.store')
        ->middleware('cobit.assessment.access:input');
    Route::post('/step4/store', [Step4Controller::class, 'store'])
        ->name('step4.store')
        ->middleware('cobit.assessment.access:input');

    foreach ($designFactorControllers as $number => [$controller]) {
        Route::post("/df{$number}/store", [$controller, 'store'])
            ->name("df{$number}.store")
            ->middleware(['cobit.assessment.access:input', "jabatan.df:{$number}"]);
    }
});

// Roadmap Capability Routes
Route::prefix('design_factor/roadmap')
    ->middleware(['auth', 'approved.user'])
    ->name('roadmap.')
    ->group(function () {
        Route::middleware('permission:design-factors.view')->group(function () {
            Route::get('/', [RoadmapController::class, 'index'])->name('index');
            Route::get('/report', [RoadmapController::class, 'report'])->name('report');
            Route::get('/step4-scope', [RoadmapController::class, 'step4Scope'])->name('step4-scope');
            Route::get('/scopes', [RoadmapController::class, 'scopingOptions'])->name('scopes');
        });

        Route::middleware('permission:design-factors.input')->group(function () {
            Route::post('/store', [RoadmapController::class, 'store'])->name('store');
            Route::post('/add-year', [RoadmapController::class, 'addYear'])->name('add-year');
            Route::post('/delete-year', [RoadmapController::class, 'deleteYear'])->name('delete-year');
        });
    });
