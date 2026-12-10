<?php

namespace App\Services\Assessment\Confirmation;

use App\Models\AssessmentConfirmation;
use App\Models\MstActivities;
use App\Models\MstEval;
use App\Models\SelfAssessmentAssignment;
use App\Models\TrsActivityeval;
use App\Models\User;
use App\Services\Assessment\SelfAssessment\SelfAssessmentWorkspaceService;
use App\Services\Assessment\Target\TargetCapabilityService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AssessmentConfirmationService
{
    public function __construct(
        private readonly SelfAssessmentWorkspaceService $workspaceService,
        private readonly TargetCapabilityService $targetCapabilities
    ) {
    }

    public function isSchemaReady(): bool
    {
        return Schema::hasTable('trs_assessment_confirmations')
            && Schema::hasColumn('mst_eval', 'confirmation_status');
    }

    public function canAccessConfirmation(MstEval $evaluation, User $user): bool
    {
        return $this->workspaceService->canAccessWorkspace($evaluation, $user);
    }

    /**
     * Build full workspace view data for an Auditee reviewing and confirming Assessor ratings.
     *
     * @return array<string, mixed>
     */
    public function buildShowData(MstEval $evaluation, User $user): array
    {
        $assignment = $this->workspaceService->findAssignment($evaluation, $user);
        if (! $assignment || $assignment->objectiveIds() === []) {
            throw new AuthorizationException('Anda tidak memiliki penugasan pada assessment ini.');
        }

        $context = $this->workspaceService->loadAssignedWorkspaceContext($evaluation, $assignment);
        $assignedObjectiveIds = $context['assigned_objective_ids'];
        $objectives = $context['objectives'];
        $assignedActivityIds = $context['assigned_activity_ids'];

        $officialRows = $assignedActivityIds === []
            ? collect()
            : TrsActivityeval::query()
                ->where('eval_id', $evaluation->eval_id)
                ->whereIn('activity_id', $assignedActivityIds)
                ->get()
                ->keyBy('activity_id');

        $confirmRows = ($this->isSchemaReady() && $assignedActivityIds !== [])
            ? AssessmentConfirmation::query()
                ->where('eval_id', $evaluation->eval_id)
                ->where('user_id', $user->id)
                ->whereIn('activity_id', $assignedActivityIds)
                ->get()
                ->keyBy('activity_id')
            : collect();

        $isSessionOpen = $evaluation->isConfirmationOpen();
        $isFinalConfirmed = $evaluation->isFinalConfirmed();
        $confirmationRows = [];

        foreach ($assignedActivityIds as $activityId) {
            /** @var TrsActivityeval|null $official */
            $official = $officialRows->get($activityId);
            /** @var AssessmentConfirmation|null $confirm */
            $confirm = $confirmRows->get($activityId);

            $confirmationRows[$activityId] = $this->formatAuditeeConfirmationRow(
                $official,
                $confirm,
                $isSessionOpen && ! $isFinalConfirmed
            );
        }

        $summary = $this->summarizeAuditeeRows($evaluation, $confirmationRows);

        return [
            'objectives' => $objectives,
            'allObjectives' => $objectives,
            'evalId' => $evaluation->eval_id,
            'evaluation' => $evaluation,
            'evidences' => $context['evidences'],
            'targetCapabilityMap' => $this->targetCapabilities->fetchTargetCapabilities($evaluation),
            'allScopes' => collect(),
            'activeScope' => null,
            'scopeDetails' => [],
            'selectedDomains' => $assignedObjectiveIds,
            'canManageAssessment' => false,
            'isSelfAssessmentMode' => false,
            'isConfirmationMode' => true,
            'selfAssessmentAssignment' => $assignment,
            'assignedGamoIds' => $assignedObjectiveIds,
            'confirmationRows' => $confirmationRows,
            'confirmationSummary' => $summary,
            'assessmentSaveUrl' => null,
            'assessmentLoadUrl' => route('assessment.confirmation.load', $evaluation->encrypted_id),
            'confirmationConfirmUrl' => route('assessment.confirmation.confirm', $evaluation->encrypted_id),
            'confirmationConfirmAllUrl' => route('assessment.confirmation.confirm-all', $evaluation->encrypted_id),
            'confirmationObjectUrl' => route('assessment.confirmation.object', $evaluation->encrypted_id),
            'selfAssessmentWorkspaceUrl' => route('assessment.self-assessment.show', $evaluation->encrypted_id),
            'backToAssessmentListUrl' => route('assessment.index'),
        ];
    }

    /**
     * Load official Assessor evaluations restricted to the Auditee's assigned GAMOs, plus confirmation state.
     *
     * @return array<string, mixed>
     */
    public function loadConfirmationData(MstEval $evaluation, User $user): array
    {
        $assignment = $this->workspaceService->findAssignment($evaluation, $user);
        if (! $assignment || $assignment->objectiveIds() === []) {
            throw new AuthorizationException('Anda tidak memiliki penugasan pada assessment ini.');
        }

        $allowedObjectiveIds = $assignment->objectiveIds();
        $activityObjectiveMap = $this->loadActivityObjectiveMap($allowedObjectiveIds);
        $allowedActivityIds = array_keys($activityObjectiveMap);

        $officialRows = $allowedActivityIds === []
            ? collect()
            : TrsActivityeval::query()
                ->where('eval_id', $evaluation->eval_id)
                ->whereIn('activity_id', $allowedActivityIds)
                ->with('activity')
                ->get();

        $notes = [];
        $evidence = [];
        $activityData = [];
        $officialByActivity = collect();

        foreach ($officialRows as $row) {
            $activityId = (int) $row->activity_id;
            $officialByActivity->put($activityId, $row);
            $notes[$activityId] = TrsActivityeval::extractNoteText($row->notes);
            $evidence[$activityId] = $row->evidence;
            $activityData[$activityId] = [
                'activity_id' => $activityId,
                'level_achieved' => $row->level_achieved,
                'evidence' => $row->evidence,
                'notes' => $notes[$activityId],
                'capability_lvl' => $row->activity?->capability_lvl,
                'objective_id' => $activityObjectiveMap[$activityId] ?? null,
            ];
        }

        $confirmRows = ($this->isSchemaReady() && $allowedActivityIds !== [])
            ? AssessmentConfirmation::query()
                ->where('eval_id', $evaluation->eval_id)
                ->where('user_id', $user->id)
                ->whereIn('activity_id', $allowedActivityIds)
                ->get()
                ->keyBy('activity_id')
            : collect();

        $canAct = $evaluation->isConfirmationOpen() && ! $evaluation->isFinalConfirmed();
        $formattedConfirmations = [];
        foreach ($allowedActivityIds as $activityId) {
            $formattedConfirmations[$activityId] = $this->formatAuditeeConfirmationRow(
                $officialByActivity->get($activityId),
                $confirmRows->get($activityId),
                $canAct
            );
        }

        return [
            'eval_id' => $evaluation->eval_id,
            'assessmentData' => [],
            'notes' => $notes,
            'evidence' => $evidence,
            'activityData' => $activityData,
            'canManageAssessment' => false,
            'confirmations' => $formattedConfirmations,
            'summary' => $this->summarizeAuditeeRows($evaluation, $formattedConfirmations),
        ];
    }

    /**
     * Confirm a single Assessor-rated activity for the logged-in Auditee.
     *
     * @return array<string, mixed>
     */
    public function confirmActivity(MstEval $evaluation, User $user, int $activityId): array
    {
        $assignment = $this->assertSessionOpenForAuditee($evaluation, $user);
        $activityObjectiveMap = $this->loadActivityObjectiveMap($assignment->objectiveIds());

        if (! isset($activityObjectiveMap[$activityId])) {
            throw new AuthorizationException('Activity berada di luar GAMO yang ditugaskan kepada Anda.');
        }

        $official = TrsActivityeval::query()
            ->where('eval_id', $evaluation->eval_id)
            ->where('activity_id', $activityId)
            ->first();

        if (! $official || $official->level_achieved === null) {
            throw ValidationException::withMessages([
                'activity_id' => 'Activity ini belum diberi rating oleh Assessor sehingga belum dapat dikonfirmasi.',
            ]);
        }

        $confirmation = DB::transaction(function () use ($evaluation, $assignment, $user, $activityId, $official): AssessmentConfirmation {
            $record = AssessmentConfirmation::updateOrCreate(
                [
                    'eval_id' => $evaluation->eval_id,
                    'user_id' => $user->id,
                    'activity_id' => $activityId,
                ],
                [
                    'assignment_id' => $assignment->id,
                    'status' => AssessmentConfirmation::STATUS_CONFIRMED,
                    'confirmed_level' => $official->level_achieved,
                    'assessor_snapshot_hash' => $this->buildSnapshotHash($official),
                    'objection_note' => null,
                    'confirmed_at' => now(),
                ]
            );

            $this->syncEvaluationConfirmationStatus($evaluation);

            return $record;
        });

        $evaluation->refresh();

        return $this->buildAuditeeMutationPayload($evaluation, $user, [
            $activityId => $this->formatAuditeeConfirmationRow(
                $official,
                $confirmation,
                $evaluation->isConfirmationOpen() && ! $evaluation->isFinalConfirmed()
            ),
        ]);
    }

    /**
     * Bulk confirm all Assessor-rated activities in the Auditee's assigned GAMOs (or one specific GAMO).
     * Unrated activities are skipped automatically.
     *
     * @return array<string, mixed>
     */
    public function confirmAll(MstEval $evaluation, User $user, ?string $objectiveId = null, bool $includeObjected = false): array
    {
        $assignment = $this->assertSessionOpenForAuditee($evaluation, $user);
        $allowedObjectiveIds = $assignment->objectiveIds();

        if ($objectiveId !== null && trim($objectiveId) !== '') {
            $normalizedObjectiveId = strtoupper(trim($objectiveId));
            if (! in_array($normalizedObjectiveId, $allowedObjectiveIds, true)) {
                throw new AuthorizationException('GAMO berada di luar penugasan Anda.');
            }
            $targetObjectiveIds = [$normalizedObjectiveId];
        } else {
            $targetObjectiveIds = $allowedObjectiveIds;
        }

        $activityObjectiveMap = $this->loadActivityObjectiveMap($targetObjectiveIds);
        $targetActivityIds = array_keys($activityObjectiveMap);

        $officialByActivity = $targetActivityIds === []
            ? collect()
            : TrsActivityeval::query()
                ->where('eval_id', $evaluation->eval_id)
                ->whereIn('activity_id', $targetActivityIds)
                ->get()
                ->keyBy('activity_id');

        $existingConfirmations = $targetActivityIds === []
            ? collect()
            : AssessmentConfirmation::query()
                ->where('eval_id', $evaluation->eval_id)
                ->where('user_id', $user->id)
                ->whereIn('activity_id', $targetActivityIds)
                ->get()
                ->keyBy('activity_id');

        $confirmedCount = 0;
        $skippedUnratedCount = 0;
        $skippedObjectedCount = 0;
        $updatedRows = [];

        DB::transaction(function () use (
            $targetActivityIds,
            $officialByActivity,
            $existingConfirmations,
            $includeObjected,
            $evaluation,
            $assignment,
            $user,
            &$confirmedCount,
            &$skippedUnratedCount,
            &$skippedObjectedCount,
            &$updatedRows
        ): void {
            $now = now();

            foreach ($targetActivityIds as $activityId) {
                /** @var TrsActivityeval|null $official */
                $official = $officialByActivity->get($activityId);
                if (! $official || $official->level_achieved === null) {
                    $skippedUnratedCount++;
                    continue;
                }

                /** @var AssessmentConfirmation|null $existing */
                $existing = $existingConfirmations->get($activityId);
                if (! $includeObjected && $existing?->status === AssessmentConfirmation::STATUS_OBJECTED) {
                    $skippedObjectedCount++;
                    continue;
                }

                $snapshotHash = $this->buildSnapshotHash($official);
                if (
                    $existing
                    && $existing->status === AssessmentConfirmation::STATUS_CONFIRMED
                    && $existing->assessor_snapshot_hash === $snapshotHash
                ) {
                    $updatedRows[$activityId] = $existing;
                    continue;
                }

                $record = AssessmentConfirmation::updateOrCreate(
                    [
                        'eval_id' => $evaluation->eval_id,
                        'user_id' => $user->id,
                        'activity_id' => $activityId,
                    ],
                    [
                        'assignment_id' => $assignment->id,
                        'status' => AssessmentConfirmation::STATUS_CONFIRMED,
                        'confirmed_level' => $official->level_achieved,
                        'assessor_snapshot_hash' => $snapshotHash,
                        'objection_note' => null,
                        'confirmed_at' => $now,
                    ]
                );

                $updatedRows[$activityId] = $record;
                $confirmedCount++;
            }

            $this->syncEvaluationConfirmationStatus($evaluation);
        });

        $evaluation->refresh();
        $canAct = $evaluation->isConfirmationOpen() && ! $evaluation->isFinalConfirmed();
        $formattedUpdated = [];

        foreach ($updatedRows as $activityId => $confirm) {
            $formattedUpdated[$activityId] = $this->formatAuditeeConfirmationRow(
                $officialByActivity->get($activityId),
                $confirm,
                $canAct
            );
        }

        return [
            'confirmed_count' => $confirmedCount,
            'skipped_unrated_count' => $skippedUnratedCount,
            'skipped_objected_count' => $skippedObjectedCount,
            ...$this->buildAuditeeMutationPayload($evaluation, $user, $formattedUpdated),
        ];
    }

    /**
     * Submit an objection with mandatory notes for an activity.
     *
     * @return array<string, mixed>
     */
    public function objectActivity(MstEval $evaluation, User $user, int $activityId, string $objectionNote): array
    {
        $assignment = $this->assertSessionOpenForAuditee($evaluation, $user);
        $activityObjectiveMap = $this->loadActivityObjectiveMap($assignment->objectiveIds());

        if (! isset($activityObjectiveMap[$activityId])) {
            throw new AuthorizationException('Activity berada di luar GAMO yang ditugaskan kepada Anda.');
        }

        $cleanNote = trim($objectionNote);
        if ($cleanNote === '') {
            throw ValidationException::withMessages([
                'objection_note' => 'Catatan keberatan wajib diisi jika tidak setuju dengan nilai Assessor.',
            ]);
        }

        $official = TrsActivityeval::query()
            ->where('eval_id', $evaluation->eval_id)
            ->where('activity_id', $activityId)
            ->first();

        $hasAssessorContent = $official !== null && (
            $official->level_achieved !== null
            || TrsActivityeval::extractNoteText($official->notes) !== null
            || trim((string) ($official->evidence ?? '')) !== ''
        );

        if (! $hasAssessorContent) {
            throw ValidationException::withMessages([
                'activity_id' => 'Belum ada penilaian Assessor pada activity ini untuk diajukan keberatan.',
            ]);
        }

        $confirmation = DB::transaction(function () use ($evaluation, $assignment, $user, $activityId, $official, $cleanNote): AssessmentConfirmation {
            $record = AssessmentConfirmation::updateOrCreate(
                [
                    'eval_id' => $evaluation->eval_id,
                    'user_id' => $user->id,
                    'activity_id' => $activityId,
                ],
                [
                    'assignment_id' => $assignment->id,
                    'status' => AssessmentConfirmation::STATUS_OBJECTED,
                    'confirmed_level' => $official->level_achieved,
                    'assessor_snapshot_hash' => $official->level_achieved !== null ? $this->buildSnapshotHash($official) : null,
                    'objection_note' => $cleanNote,
                    'confirmed_at' => null,
                ]
            );

            $this->syncEvaluationConfirmationStatus($evaluation);

            return $record;
        });

        $evaluation->refresh();

        return $this->buildAuditeeMutationPayload($evaluation, $user, [
            $activityId => $this->formatAuditeeConfirmationRow(
                $official,
                $confirmation,
                $evaluation->isConfirmationOpen() && ! $evaluation->isFinalConfirmed()
            ),
        ]);
    }

    /**
     * Reconcile confirmation rows and open/re-open the confirmation session when Assessor finishes.
     * Only objected rows and rows whose Assessor content changed are invalidated for re-confirmation.
     */
    public function openSessionOnFinish(MstEval $evaluation): void
    {
        if (! $this->isSchemaReady()) {
            return;
        }

        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->with('gamos')
            ->get();

        if ($assignments->isEmpty()) {
            $evaluation->confirmation_status = MstEval::CONFIRMATION_NONE;
            $evaluation->final_confirmed_at = null;
            $evaluation->save();

            return;
        }

        $allAssignedObjectives = $assignments
            ->flatMap(fn (SelfAssessmentAssignment $assignment): array => $assignment->objectiveIds())
            ->unique()
            ->values()
            ->all();

        $activityObjectiveMap = $this->loadActivityObjectiveMap($allAssignedObjectives);
        $ratedSnapshots = TrsActivityeval::query()
            ->where('eval_id', $evaluation->eval_id)
            ->whereNotNull('level_achieved')
            ->get()
            ->filter(fn (TrsActivityeval $row): bool => isset($activityObjectiveMap[(int) $row->activity_id]))
            ->mapWithKeys(fn (TrsActivityeval $row): array => [
                (int) $row->activity_id => $this->buildSnapshotHash($row),
            ]);

        $objectiveByUser = $assignments->mapWithKeys(fn (SelfAssessmentAssignment $assignment): array => [
            (int) $assignment->user_id => $assignment->objectiveIds(),
        ]);

        DB::transaction(function () use ($evaluation, $ratedSnapshots, $activityObjectiveMap, $objectiveByUser): void {
            $existing = AssessmentConfirmation::query()
                ->where('eval_id', $evaluation->eval_id)
                ->get();

            foreach ($existing as $row) {
                $userObjectives = $objectiveByUser->get((int) $row->user_id, []);
                $activityObjective = $activityObjectiveMap[(int) $row->activity_id] ?? null;

                if ($activityObjective === null || ! in_array($activityObjective, $userObjectives, true)) {
                    $row->delete();
                    continue;
                }

                $currentHash = $ratedSnapshots->get((int) $row->activity_id);
                if ($currentHash === null) {
                    $row->delete();
                    continue;
                }

                if ($row->status === AssessmentConfirmation::STATUS_OBJECTED) {
                    $row->status = AssessmentConfirmation::STATUS_PENDING;
                    $row->confirmed_level = null;
                    $row->assessor_snapshot_hash = null;
                    $row->confirmed_at = null;
                    $row->save();
                    continue;
                }

                if (
                    $row->status === AssessmentConfirmation::STATUS_CONFIRMED
                    && $row->assessor_snapshot_hash !== $currentHash
                ) {
                    $row->status = AssessmentConfirmation::STATUS_PENDING;
                    $row->confirmed_level = null;
                    $row->assessor_snapshot_hash = null;
                    $row->confirmed_at = null;
                    $row->save();
                }
            }

            $this->syncEvaluationConfirmationStatus($evaluation);
        });
    }

    /**
     * Pause confirmation when Assessor unlocks the assessment for revision.
     */
    public function pauseSessionOnUnlock(MstEval $evaluation): void
    {
        if (! $this->isSchemaReady()) {
            return;
        }

        $hasObjections = AssessmentConfirmation::query()
            ->where('eval_id', $evaluation->eval_id)
            ->where('status', AssessmentConfirmation::STATUS_OBJECTED)
            ->exists();

        $evaluation->final_confirmed_at = null;
        $evaluation->confirmation_status = $hasObjections
            ? MstEval::CONFIRMATION_NEEDS_REVISION
            : MstEval::CONFIRMATION_NONE;
        $evaluation->save();
    }

    /**
     * Recompute aggregate confirmation status across all assigned Auditees.
     */
    public function syncEvaluationConfirmationStatus(MstEval $evaluation): string
    {
        if (! $this->isSchemaReady()) {
            return MstEval::CONFIRMATION_NONE;
        }

        $evaluation->refresh();

        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->with('gamos')
            ->get();

        if ($assignments->isEmpty()) {
            $evaluation->confirmation_status = MstEval::CONFIRMATION_NONE;
            $evaluation->final_confirmed_at = null;
            $evaluation->save();

            return $evaluation->confirmation_status;
        }

        if ($evaluation->status !== 'finished') {
            $hasObjections = AssessmentConfirmation::query()
                ->where('eval_id', $evaluation->eval_id)
                ->where('status', AssessmentConfirmation::STATUS_OBJECTED)
                ->exists();

            $evaluation->confirmation_status = $hasObjections
                ? MstEval::CONFIRMATION_NEEDS_REVISION
                : MstEval::CONFIRMATION_NONE;
            $evaluation->final_confirmed_at = null;
            $evaluation->save();

            return $evaluation->confirmation_status;
        }

        $stats = $this->computeAggregateStats($evaluation, $assignments);

        if ($stats['objected_total'] > 0) {
            $evaluation->confirmation_status = MstEval::CONFIRMATION_NEEDS_REVISION;
            $evaluation->final_confirmed_at = null;
        } elseif (
            $stats['rated_pairs_total'] > 0
            && $stats['pending_total'] === 0
            && $stats['confirmed_total'] === $stats['rated_pairs_total']
        ) {
            $evaluation->confirmation_status = MstEval::CONFIRMATION_FINAL;
            $evaluation->final_confirmed_at ??= now();
        } else {
            $evaluation->confirmation_status = MstEval::CONFIRMATION_AWAITING;
            $evaluation->final_confirmed_at = null;
        }

        $evaluation->save();

        return $evaluation->confirmation_status;
    }

    /**
     * Enrich auditee assignments with confirmation progress counters for the assessment list page.
     *
     * @param  Collection<int, SelfAssessmentAssignment>  $assignments
     */
    public function enrichAuditeeAssignmentConfirmationStats(User $user, Collection $assignments): void
    {
        if ($assignments->isEmpty() || ! $this->isSchemaReady()) {
            return;
        }

        $evalIds = $assignments->pluck('eval_id')->unique()->values()->all();
        $allObjectiveIds = $assignments
            ->flatMap(fn (SelfAssessmentAssignment $assignment): array => $assignment->objectiveIds())
            ->unique()
            ->values()
            ->all();

        $activityObjectiveMap = $this->loadActivityObjectiveMap($allObjectiveIds);
        $ratedByEvalActivity = TrsActivityeval::query()
            ->whereIn('eval_id', $evalIds)
            ->whereNotNull('level_achieved')
            ->get(['eval_id', 'activity_id', 'level_achieved', 'evidence', 'notes'])
            ->groupBy('eval_id')
            ->map(fn (Collection $rows) => $rows->keyBy('activity_id'));

        $confirmByEvalActivity = AssessmentConfirmation::query()
            ->whereIn('eval_id', $evalIds)
            ->where('user_id', $user->id)
            ->get()
            ->groupBy('eval_id')
            ->map(fn (Collection $rows) => $rows->keyBy('activity_id'));

        foreach ($assignments as $assignment) {
            $evalRated = $ratedByEvalActivity->get($assignment->eval_id, collect());
            $evalConfirms = $confirmByEvalActivity->get($assignment->eval_id, collect());
            $allowedObjectives = $assignment->objectiveIds();

            $ratedCount = 0;
            $confirmedCount = 0;
            $objectedCount = 0;

            foreach ($activityObjectiveMap as $activityId => $objectiveId) {
                if (! in_array($objectiveId, $allowedObjectives, true)) {
                    continue;
                }

                $official = $evalRated->get($activityId);
                $confirm = $evalConfirms->get($activityId);
                $status = $this->resolveEffectiveStatus($official, $confirm);

                if ($official !== null) {
                    $ratedCount++;
                    if ($status === AssessmentConfirmation::STATUS_CONFIRMED) {
                        $confirmedCount++;
                    } elseif ($status === AssessmentConfirmation::STATUS_OBJECTED) {
                        $objectedCount++;
                    }
                } elseif ($status === AssessmentConfirmation::STATUS_OBJECTED) {
                    $objectedCount++;
                }
            }

            $assignment->setAttribute('confirmation_rated_count', $ratedCount);
            $assignment->setAttribute('confirmation_confirmed_count', $confirmedCount);
            $assignment->setAttribute('confirmation_objected_count', $objectedCount);
        }
    }

    /**
     * Build Assessor-facing confirmation summary and per-activity objection/confirmation badges.
     *
     * @return array<string, mixed>
     */
    public function buildAssessorConfirmationBoard(MstEval $evaluation): array
    {
        $empty = [
            'is_active' => false,
            'confirmation_status' => MstEval::CONFIRMATION_NONE,
            'status_label' => $evaluation->confirmationStatusLabel(),
            'status_badge_class' => $evaluation->confirmationStatusBadgeClass(),
            'final_confirmed_at' => null,
            'auditees' => [],
            'by_activity' => [],
        ];

        if (! $this->isSchemaReady()) {
            return $empty;
        }

        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->with(['user:id,name,email', 'gamos'])
            ->orderBy('id')
            ->get();

        if ($assignments->isEmpty()) {
            return $empty;
        }

        $stats = $this->computeAggregateStats($evaluation, $assignments);
        $hasConfirmationData = $evaluation->isConfirmationOpen()
            || ($evaluation->confirmation_status ?? MstEval::CONFIRMATION_NONE) !== MstEval::CONFIRMATION_NONE
            || $stats['objected_total'] > 0
            || $stats['confirmed_total'] > 0;

        if (! $hasConfirmationData) {
            return $empty;
        }

        return [
            'is_active' => true,
            'confirmation_status' => (string) ($evaluation->confirmation_status ?? MstEval::CONFIRMATION_NONE),
            'status_label' => $evaluation->confirmationStatusLabel(),
            'status_badge_class' => $evaluation->confirmationStatusBadgeClass(),
            'final_confirmed_at' => $evaluation->final_confirmed_at?->format('d M Y H:i'),
            'auditees' => $stats['per_auditee'],
            'by_activity' => $stats['by_activity'],
        ];
    }

    /**
     * Compute aggregate & per-auditee confirmation stats comparing against live official snapshots.
     *
     * @param  Collection<int, SelfAssessmentAssignment>  $assignments
     * @return array{
     *     rated_pairs_total: int,
     *     confirmed_total: int,
     *     objected_total: int,
     *     pending_total: int,
     *     per_auditee: list<array<string, mixed>>,
     *     by_activity: array<int, list<array<string, mixed>>>
     * }
     */
    private function computeAggregateStats(MstEval $evaluation, Collection $assignments): array
    {
        $allObjectiveIds = $assignments
            ->flatMap(fn (SelfAssessmentAssignment $assignment): array => $assignment->objectiveIds())
            ->unique()
            ->values()
            ->all();

        $activityObjectiveMap = $this->loadActivityObjectiveMap($allObjectiveIds);
        $activitiesByObjective = [];
        foreach ($activityObjectiveMap as $activityId => $objectiveId) {
            $activitiesByObjective[$objectiveId][] = $activityId;
        }

        $officialRows = $activityObjectiveMap === []
            ? collect()
            : TrsActivityeval::query()
                ->where('eval_id', $evaluation->eval_id)
                ->whereIn('activity_id', array_keys($activityObjectiveMap))
                ->get()
                ->keyBy('activity_id');

        $confirmRows = AssessmentConfirmation::query()
            ->where('eval_id', $evaluation->eval_id)
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->keyBy('activity_id'));

        $ratedPairsTotal = 0;
        $confirmedTotal = 0;
        $objectedTotal = 0;
        $pendingTotal = 0;
        $perAuditee = [];
        $byActivity = [];

        foreach ($assignments as $index => $assignment) {
            $userId = (int) $assignment->user_id;
            $userName = $assignment->user?->name ?? 'Auditee';
            $userConfirms = $confirmRows->get($userId, collect());

            $auditeeActivityIds = collect($assignment->objectiveIds())
                ->flatMap(fn (string $objectiveId): array => $activitiesByObjective[$objectiveId] ?? [])
                ->unique()
                ->values()
                ->all();

            $auditeeRated = 0;
            $auditeeConfirmed = 0;
            $auditeeObjected = 0;
            $auditeePending = 0;

            foreach ($auditeeActivityIds as $activityId) {
                /** @var TrsActivityeval|null $official */
                $official = $officialRows->get($activityId);
                /** @var AssessmentConfirmation|null $confirm */
                $confirm = $userConfirms->get($activityId);

                $isRated = $official !== null && $official->level_achieved !== null;
                $effectiveStatus = $this->resolveEffectiveStatus($official, $confirm);

                if ($isRated) {
                    $ratedPairsTotal++;
                    $auditeeRated++;

                    if ($effectiveStatus === AssessmentConfirmation::STATUS_CONFIRMED) {
                        $confirmedTotal++;
                        $auditeeConfirmed++;
                    } elseif ($effectiveStatus === AssessmentConfirmation::STATUS_OBJECTED) {
                        $objectedTotal++;
                        $auditeeObjected++;
                    } else {
                        $pendingTotal++;
                        $auditeePending++;
                    }
                } elseif ($effectiveStatus === AssessmentConfirmation::STATUS_OBJECTED) {
                    $objectedTotal++;
                    $auditeeObjected++;
                }

                if ($isRated || $effectiveStatus === AssessmentConfirmation::STATUS_OBJECTED) {
                    $byActivity[$activityId][] = [
                        'assignment_id' => (int) $assignment->id,
                        'auditee_index' => $index,
                        'user_name' => $userName,
                        'status' => $effectiveStatus,
                        'status_label' => match ($effectiveStatus) {
                            AssessmentConfirmation::STATUS_CONFIRMED => 'Confirmed',
                            AssessmentConfirmation::STATUS_OBJECTED => 'Keberatan',
                            default => 'Pending',
                        },
                        'status_badge_class' => match ($effectiveStatus) {
                            AssessmentConfirmation::STATUS_CONFIRMED => 'bg-success',
                            AssessmentConfirmation::STATUS_OBJECTED => 'bg-danger',
                            default => 'bg-secondary',
                        },
                        'objection_note' => $confirm?->objection_note,
                        'confirmed_at' => $confirm?->confirmed_at?->format('d M Y H:i'),
                    ];
                }
            }

            if ($auditeeObjected > 0) {
                $statusLabel = 'Ada Keberatan';
                $statusBadgeClass = 'bg-danger';
            } elseif ($auditeeRated > 0 && $auditeeConfirmed === $auditeeRated) {
                $statusLabel = 'Confirmed';
                $statusBadgeClass = 'bg-success';
            } elseif ($evaluation->isConfirmationOpen()) {
                $statusLabel = 'Menunggu Konfirmasi';
                $statusBadgeClass = 'bg-info text-dark';
            } else {
                $statusLabel = 'Belum Dibuka';
                $statusBadgeClass = 'bg-secondary';
            }

            $perAuditee[] = [
                'assignment_id' => (int) $assignment->id,
                'auditee_index' => $index,
                'name' => $userName,
                'email' => $assignment->user?->email ?? '-',
                'objective_ids' => $assignment->objectiveIds(),
                'rated_count' => $auditeeRated,
                'confirmed_count' => $auditeeConfirmed,
                'objected_count' => $auditeeObjected,
                'pending_count' => $auditeePending,
                'status_label' => $statusLabel,
                'status_badge_class' => $statusBadgeClass,
            ];
        }

        return [
            'rated_pairs_total' => $ratedPairsTotal,
            'confirmed_total' => $confirmedTotal,
            'objected_total' => $objectedTotal,
            'pending_total' => $pendingTotal,
            'per_auditee' => $perAuditee,
            'by_activity' => $byActivity,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function summarizeAuditeeRows(MstEval $evaluation, array $rows): array
    {
        $rated = 0;
        $confirmed = 0;
        $objected = 0;
        $pending = 0;

        foreach ($rows as $row) {
            if (! empty($row['is_rated'])) {
                $rated++;
                if ($row['status'] === AssessmentConfirmation::STATUS_CONFIRMED) {
                    $confirmed++;
                } elseif ($row['status'] === AssessmentConfirmation::STATUS_OBJECTED) {
                    $objected++;
                } else {
                    $pending++;
                }
            } elseif ($row['status'] === AssessmentConfirmation::STATUS_OBJECTED) {
                $objected++;
            }
        }

        return [
            'rated_count' => $rated,
            'confirmed_count' => $confirmed,
            'objected_count' => $objected,
            'pending_count' => $pending,
            'total_count' => count($rows),
            'is_session_open' => $evaluation->isConfirmationOpen(),
            'is_final_confirmed' => $evaluation->isFinalConfirmed(),
            'evaluation_status' => $evaluation->status,
            'confirmation_status' => (string) ($evaluation->confirmation_status ?? MstEval::CONFIRMATION_NONE),
            'confirmation_status_label' => $evaluation->confirmationStatusLabel(),
            'confirmation_status_badge_class' => $evaluation->confirmationStatusBadgeClass(),
            'final_confirmed_at' => $evaluation->final_confirmed_at?->format('d M Y H:i'),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $updatedRows
     * @return array<string, mixed>
     */
    private function buildAuditeeMutationPayload(MstEval $evaluation, User $user, array $updatedRows): array
    {
        $all = $this->loadConfirmationData($evaluation, $user);

        return [
            'updated_rows' => $updatedRows,
            'summary' => $all['summary'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAuditeeConfirmationRow(
        ?TrsActivityeval $official,
        ?AssessmentConfirmation $confirm,
        bool $canAct
    ): array {
        $isRated = $official !== null && $official->level_achieved !== null;
        $assessorNotes = TrsActivityeval::extractNoteText($official?->notes);
        $assessorEvidence = trim((string) ($official?->evidence ?? ''));
        $hasContent = $isRated || $assessorNotes !== null || $assessorEvidence !== '';
        $status = $this->resolveEffectiveStatus($official, $confirm);

        return [
            'is_rated' => $isRated,
            'has_content' => $hasContent,
            'assessor_level' => $official?->level_achieved,
            'status' => $status,
            'status_label' => match ($status) {
                AssessmentConfirmation::STATUS_CONFIRMED => 'Confirmed',
                AssessmentConfirmation::STATUS_OBJECTED => 'Keberatan',
                default => 'Pending',
            },
            'status_badge_class' => match ($status) {
                AssessmentConfirmation::STATUS_CONFIRMED => 'bg-success',
                AssessmentConfirmation::STATUS_OBJECTED => 'bg-danger',
                default => 'bg-secondary',
            },
            'objection_note' => $confirm?->objection_note,
            'confirmed_at' => $confirm?->confirmed_at?->format('d M Y H:i'),
            'can_confirm' => $canAct && $isRated,
            'can_object' => $canAct && $hasContent,
        ];
    }

    private function resolveEffectiveStatus(?TrsActivityeval $official, ?AssessmentConfirmation $confirm): string
    {
        if (! $confirm) {
            return AssessmentConfirmation::STATUS_PENDING;
        }

        if ($confirm->status === AssessmentConfirmation::STATUS_CONFIRMED) {
            if (
                ! $official
                || $official->level_achieved === null
                || $confirm->assessor_snapshot_hash !== $this->buildSnapshotHash($official)
            ) {
                return AssessmentConfirmation::STATUS_PENDING;
            }

            return AssessmentConfirmation::STATUS_CONFIRMED;
        }

        return $confirm->status === AssessmentConfirmation::STATUS_OBJECTED
            ? AssessmentConfirmation::STATUS_OBJECTED
            : AssessmentConfirmation::STATUS_PENDING;
    }

    private function assertSessionOpenForAuditee(MstEval $evaluation, User $user): SelfAssessmentAssignment
    {
        if (! $this->isSchemaReady()) {
            throw new AuthorizationException('Fitur konfirmasi belum tersedia (migrasi belum dijalankan).');
        }

        if (! $this->canAccessConfirmation($evaluation, $user)) {
            throw new AuthorizationException('Anda tidak memiliki penugasan pada assessment ini.');
        }

        if ($evaluation->status !== 'finished') {
            throw new AuthorizationException('Sesi konfirmasi belum dibuka. Tunggu Assessor menyelesaikan (Finish) penilaian terlebih dahulu.');
        }

        if ($evaluation->isFinalConfirmed()) {
            throw new AuthorizationException('Penilaian sudah berstatus Final - Confirmed dan tidak dapat diubah lagi.');
        }

        $assignment = $this->workspaceService->findAssignment($evaluation, $user);
        if (! $assignment || $assignment->objectiveIds() === []) {
            throw new AuthorizationException('Anda tidak memiliki penugasan pada assessment ini.');
        }

        return $assignment;
    }

    /**
     * @param  list<string>  $objectiveIds
     * @return array<int, string>
     */
    private function loadActivityObjectiveMap(array $objectiveIds): array
    {
        if ($objectiveIds === []) {
            return [];
        }

        return MstActivities::query()
            ->join('mst_practice', 'mst_activities.practice_id', '=', 'mst_practice.practice_id')
            ->whereIn('mst_practice.objective_id', $objectiveIds)
            ->pluck('mst_practice.objective_id', 'mst_activities.activity_id')
            ->mapWithKeys(fn ($objectiveId, $activityId): array => [
                (int) $activityId => strtoupper(trim((string) $objectiveId)),
            ])
            ->all();
    }

    private function buildSnapshotHash(TrsActivityeval $row): string
    {
        $evidenceLines = collect(preg_split('/\r\n|\r|\n/', (string) ($row->evidence ?? '')) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->values()
            ->all();

        $payload = [
            'level' => strtoupper(trim((string) ($row->level_achieved ?? ''))),
            'evidence' => $evidenceLines,
            'notes' => TrsActivityeval::extractNoteText($row->notes) ?? '',
        ];

        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
