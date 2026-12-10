<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Models\MstEval;
use App\Services\Assessment\Confirmation\AssessmentConfirmationService;
use App\Services\Assessment\Eval\EvaluationReadService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AssessmentConfirmationController extends Controller
{
    public function __construct(
        private readonly EvaluationReadService $evaluationReader,
        private readonly AssessmentConfirmationService $confirmationService
    ) {
    }

    public function show(Request $request, $evalId): View|RedirectResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation) {
            return redirect()->route('assessment.index')
                ->withErrors(['error' => 'Assessment tidak ditemukan.']);
        }

        $user = $request->user();
        if (! $this->confirmationService->canAccessConfirmation($evaluation, $user)) {
            abort(403, 'Anda tidak memiliki penugasan konfirmasi pada assessment ini.');
        }

        return view(
            'assessment.assessmentDetail.index',
            $this->confirmationService->buildShowData($evaluation, $user)
        );
    }

    public function load(Request $request, $evalId): JsonResponse
    {
        $resolved = $this->resolveAuthorizedJsonEvaluation($request, $evalId);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        [$evaluation, $user] = $resolved;

        return response()->json([
            'success' => true,
            'data' => $this->confirmationService->loadConfirmationData($evaluation, $user),
        ]);
    }

    public function confirm(Request $request, $evalId): JsonResponse
    {
        $resolved = $this->resolveAuthorizedJsonEvaluation($request, $evalId);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        [$evaluation, $user] = $resolved;
        $validated = $request->validate([
            'activity_id' => ['required', 'integer'],
        ]);

        try {
            $result = $this->confirmationService->confirmActivity(
                $evaluation,
                $user,
                (int) $validated['activity_id']
            );

            return response()->json([
                'success' => true,
                'message' => 'Nilai Assessor berhasil dikonfirmasi.',
                'data' => $result,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validasi gagal.',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    public function confirmAll(Request $request, $evalId): JsonResponse
    {
        $resolved = $this->resolveAuthorizedJsonEvaluation($request, $evalId);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        [$evaluation, $user] = $resolved;
        $validated = $request->validate([
            'objective_id' => ['nullable', 'string', 'max:50'],
            'include_objected' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $this->confirmationService->confirmAll(
                $evaluation,
                $user,
                $validated['objective_id'] ?? null,
                (bool) ($validated['include_objected'] ?? false)
            );

            $message = "{$result['confirmed_count']} activity berhasil dikonfirmasi.";
            if ($result['skipped_unrated_count'] > 0) {
                $message .= " {$result['skipped_unrated_count']} activity belum dinilai Assessor dilewati.";
            }
            if ($result['skipped_objected_count'] > 0) {
                $message .= " {$result['skipped_objected_count']} activity berstatus keberatan dipertahankan.";
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $result,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function object(Request $request, $evalId): JsonResponse
    {
        $resolved = $this->resolveAuthorizedJsonEvaluation($request, $evalId);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        [$evaluation, $user] = $resolved;
        $validated = $request->validate([
            'activity_id' => ['required', 'integer'],
            'objection_note' => ['required', 'string', 'max:4000'],
        ]);

        try {
            $result = $this->confirmationService->objectActivity(
                $evaluation,
                $user,
                (int) $validated['activity_id'],
                (string) $validated['objection_note']
            );

            return response()->json([
                'success' => true,
                'message' => 'Keberatan dan catatan berhasil dikirim ke Assessor.',
                'data' => $result,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first() ?: 'Validasi gagal.',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * @return array{0: MstEval, 1: \App\Models\User}|JsonResponse
     */
    private function resolveAuthorizedJsonEvaluation(Request $request, $evalId): array|JsonResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation) {
            return response()->json(['success' => false, 'message' => 'Assessment tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (! $user || ! $this->confirmationService->canAccessConfirmation($evaluation, $user)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        return [$evaluation, $user];
    }
}
