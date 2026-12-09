<?php

namespace App\Services\Assessment\SelfAssessment;

use App\Models\MstEval;
use App\Models\MstEvidence;
use App\Models\MstObjective;
use App\Models\SelfAssessmentAssignment;
use App\Models\SelfAssessmentEntry;
use App\Models\User;
use App\Services\Assessment\Eval\ActivityEvaluationService;
use App\Services\Assessment\Eval\AssessmentDataConverter;
use App\Services\Assessment\Evidence\AssessmentEvidenceService;
use App\Services\Assessment\Target\TargetCapabilityService;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class SelfAssessmentWorkspaceService
{
    public function __construct(
        private readonly AssessmentDataConverter $dataConverter,
        private readonly TargetCapabilityService $targetCapabilities,
        private readonly ?AssessmentEvidenceService $evidenceService = null,
        private readonly ?ActivityEvaluationService $activityEvaluationService = null
    ) {
    }

    public function findAssignment(MstEval $evaluation, User $user): ?SelfAssessmentAssignment
    {
        return SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->where('user_id', $user->id)
            ->with(['gamos', 'assigner:id,name,email'])
            ->first();
    }

    public function canAccessWorkspace(MstEval $evaluation, User $user): bool
    {
        if ($user->requiresAdminApproval()) {
            return false;
        }

        if (! $user->isAdmin() && ! $user->can(PermissionCatalog::AssessmentsSelfAssess) && ! $user->can(PermissionCatalog::AssessmentsInput)) {
            return false;
        }

        $assignment = $this->findAssignment($evaluation, $user);

        return $assignment !== null && $assignment->objectiveIds() !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildShowData(MstEval $evaluation, User $user): array
    {
        $assignment = $this->findAssignment($evaluation, $user);
        if (! $assignment || $assignment->objectiveIds() === []) {
            throw new AuthorizationException('Anda tidak memiliki penugasan Self-Assessment pada assessment ini.');
        }

        $assignedObjectiveIds = $assignment->objectiveIds();
        $focusAreaId = (int) ($evaluation->focus_area_id ?: 1);

        $objectives = MstObjective::query()
            ->where('focus_area_id', $focusAreaId)
            ->whereIn('objective_id', $assignedObjectiveIds)
            ->with(['practices.activities', 'practices.infoflowoutput'])
            ->orderBy('objective_id')
            ->get();

        $canManageSelfAssessment = $evaluation->status !== 'finished';
        $evidenceService = $this->evidenceService ?? app(AssessmentEvidenceService::class);
        $evidences = $evidenceService->getAvailableEvidencesForEvaluation($evaluation)
            ->map(fn (MstEvidence $evidence): array => $evidenceService->formatEvidencePayload($evidence))
            ->values();

        return [
            'objectives' => $objectives,
            'allObjectives' => $objectives,
            'evalId' => $evaluation->eval_id,
            'evaluation' => $evaluation,
            'evidences' => $evidences,
            'targetCapabilityMap' => $this->targetCapabilities->fetchTargetCapabilities($evaluation),
            'allScopes' => collect(),
            'activeScope' => null,
            'scopeDetails' => [],
            'selectedDomains' => $assignedObjectiveIds,
            'canManageAssessment' => $canManageSelfAssessment,
            'isSelfAssessmentMode' => true,
            'selfAssessmentAssignment' => $assignment,
            'assignedGamoIds' => $assignedObjectiveIds,
            'assessmentSaveUrl' => route('assessment.self-assessment.save', $evaluation->encrypted_id),
            'assessmentLoadUrl' => route('assessment.self-assessment.load', $evaluation->encrypted_id),
            'selfAssessmentSubmitUrl' => route('assessment.self-assessment.submit', $evaluation->encrypted_id),
            'selfAssessmentEvidenceStoreUrl' => route('assessment.self-assessment.evidence.store', $evaluation->encrypted_id),
            'evidenceSuggestUrl' => route('assessment.evidence.suggest-gamo', $evaluation->encrypted_id),
            'assessmentEvidenceStoreUrl' => route('assessment.self-assessment.evidence.store', $evaluation->encrypted_id),
            'backToAssessmentListUrl' => route('assessment.index'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function loadEntries(SelfAssessmentAssignment $assignment): array
    {
        $allowedObjectiveIds = $assignment->objectiveIds();

        $entries = SelfAssessmentEntry::query()
            ->where('assignment_id', $assignment->id)
            ->with(['activity.practice.objective'])
            ->get();

        $notes = [];
        $evidence = [];
        $activityData = [];

        foreach ($entries as $entry) {
            $activity = $entry->activity;
            $objectiveId = $activity?->practice?->objective?->objective_id;

            if ($objectiveId && ! in_array(strtoupper((string) $objectiveId), $allowedObjectiveIds, true)) {
                continue;
            }

            $notes[$entry->activity_id] = $entry->notes;
            $evidence[$entry->activity_id] = $entry->evidence;
            $activityData[$entry->activity_id] = [
                'activity_id' => $entry->activity_id,
                'level_achieved' => $entry->level_achieved,
                'evidence' => $entry->evidence,
                'notes' => $entry->notes,
                'capability_lvl' => $activity?->capability_lvl,
                'objective_id' => $objectiveId,
            ];
        }

        return [
            'eval_id' => $assignment->eval_id,
            'assessmentData' => [],
            'notes' => $notes,
            'evidence' => $evidence,
            'activityData' => $activityData,
            'canManageAssessment' => $assignment->evaluation?->status !== 'finished',
            'selfAssessmentStatus' => $assignment->status,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function saveEntries(SelfAssessmentAssignment $assignment, array $payload, bool $submit = false): SelfAssessmentAssignment
    {
        $evaluation = $assignment->evaluation()->firstOrFail();
        if ($evaluation->status === 'finished') {
            throw new AuthorizationException('Assessment sudah berstatus Finish dan tidak dapat diubah.');
        }

        $allowedObjectiveIds = $assignment->objectiveIds();
        if ($allowedObjectiveIds === []) {
            throw new AuthorizationException('Belum ada GAMO yang ditugaskan untuk akun Anda.');
        }

        $converted = $this->dataConverter->convertAssessmentData($payload);
        $incomingEvaluations = $converted['activity_evaluations'] ?? [];

        $incomingActivityIds = collect($incomingEvaluations)
            ->pluck('activity_id')
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $activityObjectiveMap = ($this->activityEvaluationService ?? app(ActivityEvaluationService::class))
            ->loadActivityObjectiveMap($incomingActivityIds);

        foreach ($incomingActivityIds as $activityId) {
            $objectiveId = strtoupper(trim((string) ($activityObjectiveMap[$activityId] ?? '')));
            if ($objectiveId === '' || ! in_array($objectiveId, $allowedObjectiveIds, true)) {
                throw new AuthorizationException("Activity #{$activityId} berada di luar GAMO yang ditugaskan kepada Anda.");
            }
        }

        return DB::transaction(function () use ($assignment, $evaluation, $incomingEvaluations, $incomingActivityIds, $submit): SelfAssessmentAssignment {
            SelfAssessmentEntry::query()
                ->where('assignment_id', $assignment->id)
                ->when($incomingActivityIds !== [], fn ($query) => $query->whereNotIn('activity_id', $incomingActivityIds))
                ->delete();

            foreach ($incomingEvaluations as $item) {
                $activityId = (int) $item['activity_id'];
                SelfAssessmentEntry::updateOrCreate(
                    [
                        'assignment_id' => $assignment->id,
                        'activity_id' => $activityId,
                    ],
                    [
                        'eval_id' => $evaluation->eval_id,
                        'user_id' => $assignment->user_id,
                        'level_achieved' => $item['level_achieved'],
                        'evidence' => $item['evidence'] ?? null,
                        'evidence_names' => $item['evidence_names'] ?? null,
                        'notes' => SelfAssessmentEntry::normalizeOptionalText($item['notes'] ?? null),
                    ]
                );
            }

            $assignment->status = $submit
                ? SelfAssessmentAssignment::STATUS_SUBMITTED
                : SelfAssessmentAssignment::STATUS_IN_PROGRESS;

            if ($submit) {
                $assignment->submitted_at = now();
            }

            $assignment->save();

            return $assignment->fresh(['gamos', 'entries']);
        });
    }
}
