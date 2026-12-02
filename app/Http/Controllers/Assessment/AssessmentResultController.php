<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Services\Assessment\Access\AssessmentAccessService;
use App\Services\Assessment\Eval\EvaluationReadService;
use App\Services\Assessment\Report\AssessmentResultService;
use Illuminate\Http\Request;

class AssessmentResultController extends Controller
{
    public function __construct(
        private readonly EvaluationReadService $evaluationReader,
        private readonly AssessmentAccessService $assessmentAccess,
        private readonly AssessmentResultService $assessmentResult
    ) {
    }

    public function show(Request $request, $evalId)
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);

        if (! $evaluation || ! $this->assessmentAccess->canViewResult($request->user(), $evaluation)) {
            return redirect()->route('assessment.index')->withErrors(['error' => 'Assessment not found or access denied']);
        }

        return view('assessment.result.index', $this->assessmentResult->build($evaluation, $request->user()));
    }
}
