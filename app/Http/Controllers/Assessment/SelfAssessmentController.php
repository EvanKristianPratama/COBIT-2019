<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\SaveSelfAssessmentRequest;
use App\Http\Requests\Assessment\StoreSelfAssessmentEvidenceRequest;
use App\Models\MstEvidence;
use App\Models\MstOrganization;
use App\Services\Assessment\Eval\EvaluationReadService;
use App\Services\Assessment\Evidence\AssessmentEvidenceService;
use App\Services\Assessment\Evidence\EvidenceReferenceCatalog;
use App\Services\Assessment\SelfAssessment\SelfAssessmentWorkspaceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SelfAssessmentController extends Controller
{
    public function __construct(
        private readonly EvaluationReadService $evaluationReader,
        private readonly SelfAssessmentWorkspaceService $workspaceService,
        private readonly AssessmentEvidenceService $evidenceService,
        private readonly ?EvidenceReferenceCatalog $referenceCatalog = null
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
        if (! $this->workspaceService->canAccessWorkspace($evaluation, $user)) {
            abort(403, 'Anda tidak memiliki penugasan Self-Assessment pada assessment ini.');
        }

        return view(
            'assessment.assessmentDetail.index',
            $this->workspaceService->buildShowData($evaluation, $user)
        );
    }

    public function load(Request $request, $evalId): JsonResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation) {
            return response()->json(['success' => false, 'message' => 'Assessment tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (! $this->workspaceService->canAccessWorkspace($evaluation, $user)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $assignment = $this->workspaceService->findAssignment($evaluation, $user);

        return response()->json([
            'success' => true,
            'data' => $this->workspaceService->loadEntries($assignment),
        ]);
    }

    public function save(SaveSelfAssessmentRequest $request, $evalId): JsonResponse
    {
        return $this->persist($request, $evalId, false);
    }

    public function submit(SaveSelfAssessmentRequest $request, $evalId): JsonResponse
    {
        return $this->persist($request, $evalId, true);
    }

    public function storeEvidence(StoreSelfAssessmentEvidenceRequest $request, $evalId): JsonResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation) {
            return response()->json(['success' => false, 'message' => 'Assessment tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (! $this->workspaceService->canAccessWorkspace($evaluation, $user)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        if ($evaluation->status === 'finished') {
            return response()->json(['success' => false, 'message' => 'Assessment sudah berstatus Finish.'], 403);
        }

        $referenceCatalog = $this->referenceCatalog ?? app(EvidenceReferenceCatalog::class);
        $extra = $request->validate(array_merge(
            ['save_as_company_master' => ['sometimes', 'boolean']],
            $referenceCatalog->rules()
        ));

        $saveAsCompanyMaster = (bool) ($extra['save_as_company_master'] ?? false);
        $organizationId = $this->evidenceService->resolveOrganizationId($evaluation);
        $attributes = [
            ...$request->validated(),
            'organization_id' => $organizationId,
            'created_by' => $user->id,
        ];

        $evidence = DB::transaction(function () use ($evaluation, $attributes, $extra, $saveAsCompanyMaster, $organizationId, $referenceCatalog) {
            if ($saveAsCompanyMaster && $organizationId !== null) {
                $organization = MstOrganization::find($organizationId);
                if ($organization) {
                    $evidence = $this->evidenceService->storeForOrganization($organization, $attributes);
                    $referenceCatalog->synchronize($evidence, $extra);

                    return $evidence;
                }
            }

            $evidence = $this->evidenceService->store($evaluation, $attributes);
            $referenceCatalog->synchronize($evidence, $extra);

            return $evidence;
        });

        if ($referenceCatalog->available()) {
            $evidence->load('references');
        }

        return response()->json([
            'success' => true,
            'message' => 'Evidence berhasil ditambahkan.',
            'data' => $this->evidenceService->formatEvidencePayload($evidence),
        ]);
    }

    public function updateEvidence(StoreSelfAssessmentEvidenceRequest $request, $evalId, int $evidenceId): JsonResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation) {
            return response()->json(['success' => false, 'message' => 'Assessment tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (! $this->workspaceService->canAccessWorkspace($evaluation, $user)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        if ($evaluation->status === 'finished') {
            return response()->json(['success' => false, 'message' => 'Assessment sudah berstatus Finish.'], 403);
        }

        $evidence = MstEvidence::query()->findOrFail($evidenceId);
        if ((int) $evidence->eval_id !== (int) $evaluation->eval_id || (int) $evidence->created_by !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Anda hanya dapat mengubah evidence yang Anda buat sendiri.'], 403);
        }

        $updated = $this->evidenceService->update($evidence, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Evidence berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    private function persist(SaveSelfAssessmentRequest $request, $evalId, bool $submit): JsonResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation) {
            return response()->json(['success' => false, 'message' => 'Assessment tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (! $this->workspaceService->canAccessWorkspace($evaluation, $user)) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $assignment = $this->workspaceService->findAssignment($evaluation, $user);

        try {
            $updated = $this->workspaceService->saveEntries($assignment, $request->validated(), $submit);

            return response()->json([
                'success' => true,
                'message' => $submit
                    ? 'Self-assessment berhasil dikirim ke Assessor.'
                    : 'Draft self-assessment berhasil disimpan.',
                'status' => $updated->status,
                'status_label' => $updated->statusLabel(),
            ]);
        } catch (AuthorizationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 403);
        }
    }
}
