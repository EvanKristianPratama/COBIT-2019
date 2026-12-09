<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssessmentEval\PreviousEvidenceRequest;
use App\Http\Requests\AssessmentEval\UpsertEvidenceRequest;
use App\Models\MstEvidence;
use App\Models\MstOrganization;
use App\Models\TrsEvalDetail;
use App\Models\TrsScoping;
use App\Services\Assessment\Access\AssessmentAccessService;
use App\Services\Assessment\Eval\EvaluationReadService;
use App\Services\Assessment\Evidence\AssessmentEvidenceService;
use App\Services\Assessment\Evidence\EvidenceGamoSuggestionService;
use App\Services\Assessment\Evidence\EvidenceReferenceCatalog;
use App\Services\Assessment\SelfAssessment\SelfAssessmentWorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class EvidenceController extends Controller
{
    public function __construct(
        protected EvaluationReadService $evaluationReader,
        protected AssessmentEvidenceService $assessmentEvidenceService,
        protected AssessmentAccessService $assessmentAccessService,
        protected ?EvidenceReferenceCatalog $referenceCatalog = null,
        protected ?EvidenceGamoSuggestionService $gamoSuggestionService = null,
        protected ?SelfAssessmentWorkspaceService $workspaceService = null
    ) {
    }

    public function index($evalId)
    {
        try {
            $evaluation = $this->evaluationReader->getEvaluationById($evalId);
            
            if (!$evaluation) {
                return redirect()->route('assessment.index')->withErrors(['error' => 'Assessment not found']);
            }

            $currentUser = Auth::user();
            if (! $this->assessmentAccessService->canView($currentUser, $evaluation)) {
                return redirect()->route('assessment.index')->withErrors(['error' => 'Access denied']);
            }

            $evidences = $this->assessmentEvidenceService->getEvidences($evaluation);
            $canManageAssessment = $this->assessmentAccessService->canManage($currentUser, $evaluation);

            return view('assessment.assessmentDetail.evidence', compact('evaluation', 'evidences', 'evalId', 'canManageAssessment'));

        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['error' => 'Failed to load evidence: ' . $e->getMessage()]);
        }
    }

    public function previous(PreviousEvidenceRequest $request, $evalId)
    {
        try {
            $evaluation = $this->evaluationReader->getEvaluationById($evalId);
            if (!$evaluation) return response()->json(['success' => false, 'message' => 'Assessment not found'], 404);

            $currentUser = Auth::user();
            if (!$this->assessmentAccessService->canView($currentUser, $evaluation)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }

            $previousEvidences = $this->assessmentEvidenceService->getPreviousEvidences(
                $evaluation,
                $request->validated()
            );

            return response()->json([
                'success' => true, 
                'data' => $previousEvidences['data'],
                'pagination' => $previousEvidences['pagination'],
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch previous evidences', ['eval_id' => $evalId, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Failed to load previous evidences'], 500);
        }
    }

    public function store(UpsertEvidenceRequest $request, $evalId)
    {
        try {
            $evaluation = $this->evaluationReader->getEvaluationById($evalId);

            if (!$evaluation || ! $this->assessmentAccessService->canManage(Auth::user(), $evaluation)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }

            $referenceCatalog = $this->referenceCatalog ?? app(EvidenceReferenceCatalog::class);
            $extra = $request->validate(array_merge(
                ['save_as_company_master' => ['sometimes', 'boolean']],
                $referenceCatalog->rules()
            ));

            $saveAsCompanyMaster = (bool) ($extra['save_as_company_master'] ?? false);
            $organizationId = $this->assessmentEvidenceService->resolveOrganizationId($evaluation);
            $attributes = $request->validated();
            $attributes['created_by'] = Auth::id();

            $evidence = DB::transaction(function () use ($evaluation, $attributes, $extra, $saveAsCompanyMaster, $organizationId, $referenceCatalog) {
                if ($saveAsCompanyMaster && $organizationId !== null) {
                    $organization = MstOrganization::find($organizationId);
                    if ($organization) {
                        $evidence = $this->assessmentEvidenceService->storeForOrganization($organization, $attributes);
                        $referenceCatalog->synchronize($evidence, $extra);

                        return $evidence;
                    }
                }

                $evidence = $this->assessmentEvidenceService->store($evaluation, $attributes);
                $referenceCatalog->synchronize($evidence, $extra);

                return $evidence;
            });

            if ($referenceCatalog->available()) {
                $evidence->load('references');
            }

            return response()->json([
                'success' => true,
                'message' => 'Evidence added successfully',
                'data' => $this->assessmentEvidenceService->formatEvidencePayload($evidence),
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'Validation error',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error("Failed to store evidence", ['eval_id' => $evalId, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Failed to store evidence: ' . $e->getMessage()], 500);
        }
    }

    public function suggestGamo(Request $request, $evalId): JsonResponse
    {
        $evaluation = $this->evaluationReader->getEvaluationById($evalId);
        if (! $evaluation) {
            return response()->json(['success' => false, 'message' => 'Assessment tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $workspaceService = $this->workspaceService ?? app(SelfAssessmentWorkspaceService::class);
        $canManageOfficial = $this->assessmentAccessService->canManage($user, $evaluation);
        $canAccessSelfAssess = $workspaceService->canAccessWorkspace($evaluation, $user);

        if (! $canManageOfficial && ! $canAccessSelfAssess) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'mode' => ['nullable', Rule::in(['official', 'self_assessment'])],
            'scope_id' => ['nullable', 'integer'],
            'evidence_id' => ['nullable', 'integer'],
            'judul_dokumen' => ['nullable', 'string', 'max:255'],
            'no_dokumen' => ['nullable', 'string', 'max:100'],
            'summary' => ['nullable', 'string'],
            'link' => ['nullable', 'string'],
            'tipe' => ['nullable', 'string', 'max:100'],
            'ket_tipe' => ['nullable', 'string', 'max:255'],
            'grup' => ['nullable', 'string', 'max:100'],
            'attached_map' => ['nullable', 'array'],
        ]);

        $useSelfAssessmentScope = ! $canManageOfficial
            || (($validated['mode'] ?? null) === 'self_assessment' && $canAccessSelfAssess);

        if ($useSelfAssessmentScope) {
            $assignment = $workspaceService->findAssignment($evaluation, $user);
            if (! $assignment || $assignment->objectiveIds() === []) {
                return response()->json(['success' => false, 'message' => 'Tidak ada GAMO yang ditugaskan.'], 403);
            }
            $allowedObjectiveIds = $assignment->objectiveIds();
            $scopeObjectiveIds = $allowedObjectiveIds;
        } else {
            $allScopes = TrsScoping::where('eval_id', $evaluation->eval_id)->get();
            $activeScope = ! empty($validated['scope_id'])
                ? $allScopes->firstWhere('id', (int) $validated['scope_id'])
                : $allScopes->first();

            $scopeObjectiveIds = $activeScope
                ? TrsEvalDetail::where('scoping_id', $activeScope->id)->pluck('domain_id')->map(fn ($d): string => strtoupper(trim((string) $d)))->unique()->values()->all()
                : TrsEvalDetail::whereIn('scoping_id', $allScopes->pluck('id'))->pluck('domain_id')->map(fn ($d): string => strtoupper(trim((string) $d)))->unique()->values()->all();

            $allowedObjectiveIds = $scopeObjectiveIds !== [] ? $scopeObjectiveIds : null;
        }

        $suggestionService = $this->gamoSuggestionService ?? app(EvidenceGamoSuggestionService::class);
        $input = Arr::only($validated, ['judul_dokumen', 'no_dokumen', 'summary', 'link', 'tipe', 'ket_tipe', 'grup']);
        $existingTitle = (string) ($input['judul_dokumen'] ?? '');

        if (! empty($validated['evidence_id'])) {
            $organizationId = $this->assessmentEvidenceService->resolveOrganizationId($evaluation);
            $evidence = MstEvidence::findOrFail((int) $validated['evidence_id']);
            $belongsToEval = (int) $evidence->eval_id === (int) $evaluation->eval_id;
            $belongsToOrgMaster = $evidence->eval_id === null
                && $organizationId !== null
                && (int) $evidence->organization_id === $organizationId;

            if (! $belongsToEval && ! $belongsToOrgMaster) {
                return response()->json(['success' => false, 'message' => 'Evidence tidak milik assessment/company ini.'], 403);
            }

            $existingTitle = (string) ($evidence->judul_dokumen ?? '');
            $input = $suggestionService->mergeWithEvidence($input, $evidence);
        }

        $result = $suggestionService->suggest($input, [
            'focus_area_id' => (int) ($evaluation->focus_area_id ?: 1),
            'allowed_objective_ids' => $allowedObjectiveIds,
            'scope_objective_ids' => $scopeObjectiveIds,
            'include_activities' => true,
            'limit' => 8,
            'existing_evidence_title' => $existingTitle,
            'attached_map' => is_array($validated['attached_map'] ?? null) ? $validated['attached_map'] : [],
        ]);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function update(UpsertEvidenceRequest $request, $evidenceId)
    {
        try {
            $evidence = MstEvidence::findOrFail($evidenceId);
            $evaluation = $this->evaluationReader->getEvaluationById($evidence->eval_id);

            if (!$evaluation || ! $this->assessmentAccessService->canManage(Auth::user(), $evaluation)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }

            $evidence = $this->assessmentEvidenceService->update($evidence, $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Evidence updated successfully',
                'data' => $evidence
            ]);

        } catch (\Exception $e) {
            Log::error("Failed to update evidence", ['evidence_id' => $evidenceId, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Failed to update evidence: ' . $e->getMessage()], 500);
        }
    }
}
