<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assessment\StoreSelfAssessmentAssignmentRequest;
use App\Http\Requests\Assessment\SyncGamoAssigneesRequest;
use App\Http\Requests\Assessment\UpdateSelfAssessmentAssignmentRequest;
use App\Models\SelfAssessmentAssignment;
use App\Services\Assessment\List\AssessmentListService;
use App\Services\Assessment\SelfAssessment\SelfAssessmentAssignmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SelfAssessmentAssignmentController extends Controller
{
    public function __construct(
        private readonly AssessmentListService $assessmentListService,
        private readonly SelfAssessmentAssignmentService $assignmentService
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user && $this->assignmentService->canManageAssignments($user), 403);

        $directoryData = $this->assessmentListService->getDirectoryData(
            $user,
            $request->only(['q', 'year', 'organization_id', 'status', 'sort_by', 'sort_direction'])
        );

        return view('assessment.assignments.index', [
            ...$directoryData,
            'manageableOrganizations' => $this->assignmentService->manageableOrganizations($user),
        ]);
    }

    public function context(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $this->assignmentService->canManageAssignments($user), 403);

        $validated = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:mst_organization,organization_id'],
            'eval_id' => ['nullable', 'integer', 'exists:mst_eval,eval_id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        try {
            $data = $this->assignmentService->contextForOrganization(
                $user,
                (int) $validated['organization_id'],
                isset($validated['eval_id']) ? (int) $validated['eval_id'] : null,
                isset($validated['user_id']) ? (int) $validated['user_id'] : null
            );

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (AuthorizationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 403);
        }
    }

    public function store(StoreSelfAssessmentAssignmentRequest $request): JsonResponse|RedirectResponse
    {
        $assignment = $this->assignmentService->upsertAssignment($request->user(), $request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Penugasan Self-Assessment berhasil disimpan.',
                'data' => [
                    'id' => $assignment->id,
                    'eval_id' => $assignment->eval_id,
                    'user_id' => $assignment->user_id,
                    'objective_ids' => $assignment->objectiveIds(),
                ],
            ]);
        }

        return back()->with('success', 'Penugasan Self-Assessment berhasil disimpan.');
    }

    /**
     * Set the auditees ("pengisi") of one GAMO from the user checklist, then return the refreshed context.
     */
    public function syncGamo(SyncGamoAssigneesRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->assignmentService->syncGamoAssignees($request->user(), $validated);

        return response()->json([
            'success' => true,
            'message' => "Pengisi {$validated['objective_id']} diperbarui: {$result['added']} ditambah, {$result['removed']} dihapus.",
            'data' => $this->assignmentService->contextForOrganization(
                $request->user(),
                (int) $validated['organization_id'],
                (int) $validated['eval_id']
            ),
        ]);
    }

    public function update(UpdateSelfAssessmentAssignmentRequest $request, SelfAssessmentAssignment $assignment): JsonResponse|RedirectResponse
    {
        $updated = $this->assignmentService->updateAssignmentGamos($request->user(), $assignment, $request->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'GAMO penugasan berhasil diperbarui.',
                'data' => [
                    'id' => $updated->id,
                    'objective_ids' => $updated->objectiveIds(),
                ],
            ]);
        }

        return back()->with('success', 'GAMO penugasan berhasil diperbarui.');
    }

    public function destroy(Request $request, SelfAssessmentAssignment $assignment): JsonResponse|RedirectResponse
    {
        $this->assignmentService->revokeAssignment($request->user(), $assignment);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Penugasan Self-Assessment berhasil dicabut.',
            ]);
        }

        return back()->with('success', 'Penugasan Self-Assessment berhasil dicabut.');
    }
}
