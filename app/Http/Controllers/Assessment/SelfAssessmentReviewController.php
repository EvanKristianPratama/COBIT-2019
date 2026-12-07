<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\AdoptSelfAssessmentRequest;
use App\Models\SelfAssessmentAssignment;
use App\Services\Assessment\Access\AssessmentAccessService;
use App\Services\Assessment\Eval\EvaluationReadService;
use App\Services\Assessment\SelfAssessment\SelfAssessmentReviewService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SelfAssessmentReviewController extends Controller
{
    public function __construct(
        private readonly EvaluationReadService $evaluationReader,
        private readonly AssessmentAccessService $assessmentAccessService,
        private readonly SelfAssessmentReviewService $reviewService
    ) {
    }

    public function show(Request $request, $evalId): View|RedirectResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation || ! $this->assessmentAccessService->canManage($request->user(), $evaluation)) {
            return redirect()->route('assessment.index')
                ->withErrors(['error' => 'Assessment tidak ditemukan atau akses ditolak.']);
        }

        return view(
            'assessment.self_assessment.review',
            $this->reviewService->buildReviewData(
                $evaluation,
                $request->integer('assignment_id') ?: null
            )
        );
    }

    public function adopt(AdoptSelfAssessmentRequest $request, $evalId): JsonResponse|RedirectResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation || ! $this->assessmentAccessService->canManage($request->user(), $evaluation)) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
            }

            return redirect()->route('assessment.index')->withErrors(['error' => 'Akses ditolak.']);
        }

        $validated = $request->validated();
        $assignment = SelfAssessmentAssignment::query()->findOrFail((int) $validated['assignment_id']);

        $adoptedCount = $this->reviewService->adoptEntries(
            $evaluation,
            $assignment,
            $request->user(),
            $validated['activity_ids']
        );

        $message = $adoptedCount > 0
            ? "{$adoptedCount} activity berhasil diadopsi ke penilaian utama."
            : 'Tidak ada entry self-assessment yang dapat diadopsi.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'adopted_count' => $adoptedCount,
            ]);
        }

        return redirect()
            ->route('assessment.self-assessment.review', [
                'evalId' => $evaluation->encrypted_id,
                'assignment_id' => $assignment->id,
            ])
            ->with('success', $message);
    }
}
