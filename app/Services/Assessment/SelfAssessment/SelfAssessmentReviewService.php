<?php

namespace App\Services\Assessment\SelfAssessment;

use App\Models\MstEval;
use App\Models\MstObjective;
use App\Models\SelfAssessmentAssignment;
use App\Models\SelfAssessmentEntry;
use App\Models\TrsActivityeval;
use App\Models\User;
use App\Services\Assessment\Eval\ActivityEvaluationService;
use App\Services\Assessment\Evidence\AssessmentEvidenceService;
use App\Services\Assessment\Scoring\CalculatedScoreService;
use App\Services\Assessment\Scoring\ObjectiveAssessmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SelfAssessmentReviewService
{
    public function __construct(
        private readonly ActivityEvaluationService $activityEvaluationService,
        private readonly CalculatedScoreService $calculatedScores,
        private readonly ?AssessmentEvidenceService $evidenceService = null,
        private readonly ?ObjectiveAssessmentService $objectiveAssessment = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function buildReviewData(MstEval $evaluation, ?int $selectedAssignmentId = null): array
    {
        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->with([
                'user:id,name,email,jabatan,role,access_profile',
                'assigner:id,name,email',
                'gamos',
                'entries.adopter:id,name',
            ])
            ->orderByDesc('updated_at')
            ->get();

        $selectedAssignment = $selectedAssignmentId
            ? $assignments->firstWhere('id', $selectedAssignmentId)
            : $assignments->first();

        $comparisonGroups = collect();

        if ($selectedAssignment) {
            $assignedObjectiveIds = $selectedAssignment->objectiveIds();
            $focusAreaId = (int) ($evaluation->focus_area_id ?: 1);

            $objectives = $assignedObjectiveIds === []
                ? collect()
                : MstObjective::query()
                    ->where('focus_area_id', $focusAreaId)
                    ->whereIn('objective_id', $assignedObjectiveIds)
                    ->with(['practices.activities'])
                    ->orderBy('objective_id')
                    ->get();

            $selfEntries = $selectedAssignment->entries->keyBy('activity_id');

            // Pure self-assessment view: only the auditee's answers, no official assessor values.
            $comparisonGroups = $objectives->map(function (MstObjective $objective) use ($selfEntries): array {
                $rows = collect();

                foreach ($objective->practices as $practice) {
                    // COBIT numbering: activities are numbered 1..n within each practice.
                    $activityNumber = 0;
                    foreach ($practice->activities->sortBy('activity_id') as $activity) {
                        $selfEntry = $selfEntries->get($activity->activity_id);
                        $activityNumber++;

                        $rows->push([
                            'activity_id' => (int) $activity->activity_id,
                            'activity_number' => $activityNumber,
                            'practice_id' => trim((string) $practice->practice_id, '" '),
                            'practice_name' => trim((string) $practice->practice_name, '" '),
                            'capability_lvl' => (int) ($activity->capability_lvl ?? 0),
                            'description' => trim((string) $activity->description, '" '),
                            'self_entry' => $selfEntry,
                        ]);
                    }
                }

                return [
                    'objective_id' => $objective->objective_id,
                    'objective_name' => trim((string) $objective->objective, '" '),
                    // Natural COBIT reading order: practice, then activity.
                    'rows' => $rows->sortBy(['practice_id', 'activity_id'])->values(),
                    'filled_count' => $rows->filter(fn (array $row): bool => $row['self_entry'] !== null)->count(),
                ];
            });
        }

        $evidenceService = $this->evidenceService ?? app(AssessmentEvidenceService::class);
        $rawEvidences = $evidenceService->getAvailableEvidencesForEvaluation($evaluation);
        $evidences = $rawEvidences
            ->map(fn ($evidence): array => $evidenceService->formatEvidencePayload($evidence))
            ->values();

        return [
            'evaluation' => $evaluation,
            'assignments' => $assignments,
            'selectedAssignment' => $selectedAssignment,
            'comparisonGroups' => $comparisonGroups,
            'evidences' => $evidences,
        ];
    }

    /**
     * Collective answers of every auditee assigned to the evaluation, keyed by activity,
     * for the Assessor's official assessment detail page. Answers are suggestions only:
     * nothing here writes to trs_activityeval.
     *
     * @return array{
     *     auditees: list<array<string, mixed>>,
     *     answers: array<int, list<array<string, mixed>>>,
     *     assigned_gamos: list<string>,
     *     gamo_scores: array<string, list<array<string, mixed>>>
     * }
     */
    public function buildAnswerBoard(MstEval $evaluation): array
    {
        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->with(['user:id,name,email', 'gamos', 'entries'])
            ->orderBy('id')
            ->get();

        if ($assignments->isEmpty()) {
            return ['auditees' => [], 'answers' => [], 'assigned_gamos' => [], 'gamo_scores' => []];
        }

        $assignedGamos = $assignments
            ->flatMap(fn (SelfAssessmentAssignment $assignment): array => $assignment->objectiveIds())
            ->unique()
            ->sort()
            ->values()
            ->all();

        $focusAreaId = (int) ($evaluation->focus_area_id ?: 1);
        $objectivesById = MstObjective::query()
            ->where('focus_area_id', $focusAreaId)
            ->whereIn('objective_id', $assignedGamos)
            ->with('practices.activities')
            ->get()
            ->keyBy(fn (MstObjective $objective): string => strtoupper(trim((string) $objective->objective_id)));

        $activityObjectiveMap = collect();
        $activityIdsByObjective = [];
        foreach ($objectivesById as $objectiveId => $objective) {
            $ids = [];
            foreach ($objective->practices as $practice) {
                foreach ($practice->activities as $activity) {
                    $activityId = (int) $activity->activity_id;
                    $activityObjectiveMap->put($activityId, $objectiveId);
                    $ids[$activityId] = true;
                }
            }
            $activityIdsByObjective[$objectiveId] = array_keys($ids);
        }

        $objectiveAssessment = $this->objectiveAssessment ?? app(ObjectiveAssessmentService::class);
        $auditees = [];
        $answers = [];
        $gamoScores = [];

        foreach ($assignments->values() as $index => $assignment) {
            $allowedObjectiveIds = $assignment->objectiveIds();
            $isSubmitted = $assignment->status === SelfAssessmentAssignment::STATUS_SUBMITTED;
            $userName = $assignment->user?->name ?? 'Auditee';
            $ratedCount = 0;

            foreach ($assignment->entries as $entry) {
                $objectiveId = $activityObjectiveMap->get((int) $entry->activity_id);
                if ($objectiveId === null || ! in_array($objectiveId, $allowedObjectiveIds, true)) {
                    continue;
                }

                $evidenceNames = $entry->normalizedEvidenceNames();
                $noteText = $entry->normalizedNotes();
                if ($entry->level_achieved === null && $evidenceNames === [] && $noteText === null) {
                    continue;
                }

                if ($entry->level_achieved !== null) {
                    $ratedCount++;
                }

                $answers[(int) $entry->activity_id][] = [
                    'assignment_id' => (int) $assignment->id,
                    'auditee_index' => $index,
                    'user_name' => $userName,
                    'level' => $entry->level_achieved,
                    'level_class' => SelfAssessmentEntry::ratingCssClassFor($entry->level_achieved),
                    'evidence' => $evidenceNames,
                    'notes' => $noteText,
                    'submitted' => $isSubmitted,
                    'adopted' => $entry->adopted_at !== null,
                ];
            }

            $entriesByActivity = $assignment->entries->toBase()->keyBy('activity_id');
            $gamoProgress = [];
            $unlockedRatedTotal = 0;
            $unlockedActivitiesTotal = 0;

            foreach ($allowedObjectiveIds as $objectiveId) {
                $objective = $objectivesById->get($objectiveId);
                if (! $objective) {
                    $gamoProgress[$objectiveId] = [
                        'objective_id' => $objectiveId,
                        'unlocked_rated_count' => 0,
                        'unlocked_total_activities' => 0,
                        'total_activities' => 0,
                        'percent' => 0,
                        'status' => 'not_started',
                        'status_label' => 'Belum Dinilai',
                        'unlocked_levels' => [],
                    ];
                    continue;
                }

                $progress = $objectiveAssessment->calculateUnlockedProgress($objective, $entriesByActivity);
                $gamoProgress[$objectiveId] = $progress;
                $unlockedRatedTotal += $progress['unlocked_rated_count'];
                $unlockedActivitiesTotal += $progress['unlocked_total_activities'];

                $gamoScores[$objectiveId][] = $this->buildGamoScoreRow(
                    $index,
                    $userName,
                    $assignment,
                    $objective,
                    $activityIdsByObjective[$objectiveId] ?? [],
                    $entriesByActivity,
                    $objectiveAssessment
                );
            }

            $auditees[] = [
                'assignment_id' => (int) $assignment->id,
                'auditee_index' => $index,
                'name' => $userName,
                'initials' => $this->initials($userName),
                'email' => $assignment->user?->email ?? '-',
                'objective_ids' => $allowedObjectiveIds,
                'status_label' => $assignment->statusLabel(),
                'status_badge_class' => $assignment->statusBadgeClass(),
                'submitted_at' => $assignment->submitted_at?->format('d M Y H:i'),
                'rated_count' => $ratedCount,
                'total_activities' => collect($allowedObjectiveIds)
                    ->sum(fn (string $objectiveId): int => count($activityIdsByObjective[$objectiveId] ?? [])),
                'unlocked_rated_count' => $unlockedRatedTotal,
                'unlocked_total_activities' => $unlockedActivitiesTotal,
                'gamo_progress' => $gamoProgress,
            ];
        }

        return [
            'auditees' => $auditees,
            'answers' => $answers,
            'assigned_gamos' => $assignedGamos,
            'gamo_scores' => $gamoScores,
        ];
    }

    /**
     * Read-only per-GAMO summary rows of other auditees in the same evaluation for peer visibility in Summary Result.
     * Excludes raw activity answers, notes, and evidence details.
     *
     * @return list<array<string, mixed>>
     */
    public function buildOtherAuditeeSummaryRows(MstEval $evaluation, User $currentUser): array
    {
        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->where('user_id', '!=', $currentUser->id)
            ->with(['user:id,name', 'gamos', 'entries'])
            ->orderBy('id')
            ->get();

        if ($assignments->isEmpty()) {
            return [];
        }

        $assignedGamos = $assignments
            ->flatMap(fn (SelfAssessmentAssignment $assignment): array => $assignment->objectiveIds())
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($assignedGamos === []) {
            return [];
        }

        $focusAreaId = (int) ($evaluation->focus_area_id ?: 1);
        $objectivesById = MstObjective::query()
            ->where('focus_area_id', $focusAreaId)
            ->whereIn('objective_id', $assignedGamos)
            ->with('practices.activities')
            ->get()
            ->keyBy(fn (MstObjective $objective): string => strtoupper(trim((string) $objective->objective_id)));

        $activityIdsByObjective = [];
        foreach ($objectivesById as $objectiveId => $objective) {
            $activityIdsByObjective[$objectiveId] = $objective->practices
                ->flatMap(fn ($practice) => $practice->activities)
                ->pluck('activity_id')
                ->map(fn ($id): int => (int) $id)
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $objectiveAssessment = $this->objectiveAssessment ?? app(ObjectiveAssessmentService::class);
        $rows = [];

        foreach ($assignments->values() as $index => $assignment) {
            $userName = $assignment->user?->name ?? 'Auditee';
            $entriesByActivity = $assignment->entries->toBase()->keyBy('activity_id');

            foreach ($assignment->objectiveIds() as $objectiveId) {
                $objective = $objectivesById->get($objectiveId);
                if (! $objective) {
                    continue;
                }

                $scoreRow = $this->buildGamoScoreRow(
                    $index,
                    $userName,
                    $assignment,
                    $objective,
                    $activityIdsByObjective[$objectiveId] ?? [],
                    $entriesByActivity,
                    $objectiveAssessment
                );

                $rows[] = [
                    ...$scoreRow,
                    'domain' => preg_replace('/\d+/', '', $objectiveId) ?: $objectiveId,
                    'objective_id' => $objectiveId,
                    'objective_name' => trim((string) ($objective->objective ?? $objectiveId), '" '),
                ];
            }
        }

        return $rows;
    }

    /**
     * Compute per-GAMO COBIT capability metrics for one auditee assignment using official scoring rules.
     *
     * @param  list<int>  $activityIds
     * @param  Collection<int|string, SelfAssessmentEntry>  $entriesByActivity
     * @return array<string, mixed>
     */
    private function buildGamoScoreRow(
        int $auditeeIndex,
        string $userName,
        SelfAssessmentAssignment $assignment,
        MstObjective $objective,
        array $activityIds,
        Collection $entriesByActivity,
        ObjectiveAssessmentService $objectiveAssessment
    ): array {
        $gamoEntries = $entriesByActivity->only($activityIds);
        $filledCount = $gamoEntries->filter(
            fn (SelfAssessmentEntry $entry): bool => $entry->level_achieved !== null
                || $entry->normalizedEvidenceNames() !== []
                || $entry->normalizedNotes() !== null
        )->count();
        $ratedCount = $gamoEntries->whereNotNull('level_achieved')->count();
        $metrics = $objectiveAssessment->calculateObjectiveAssessmentMetrics($objective, $gamoEntries);

        return [
            'assignment_id' => (int) $assignment->id,
            'auditee_index' => $auditeeIndex,
            'user_name' => $userName,
            'status_label' => $assignment->statusLabel(),
            'submitted' => $assignment->status === SelfAssessmentAssignment::STATUS_SUBMITTED,
            'filled_count' => $filledCount,
            'rated_count' => $ratedCount,
            'total_activities' => count($activityIds),
            'has_progress' => $filledCount > 0,
            'level' => (int) $metrics['final_level'],
            'value_label' => (string) $metrics['display_value_label'],
            'rating_string' => (string) $metrics['rating_string'],
        ];
    }

    private function initials(string $name): string
    {
        $initials = collect(preg_split('/\s+/', trim($name)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : '?';
    }

    /**
     * Copy selected self-assessment entries into official trs_activityeval without purging other activities.
     *
     * @param  array<int, int|string>  $activityIds
     */
    public function adoptEntries(MstEval $evaluation, SelfAssessmentAssignment $assignment, User $assessor, array $activityIds): int
    {
        if ($evaluation->status === 'finished') {
            throw new AuthorizationException('Assessment sudah berstatus Finish dan tidak dapat diubah.');
        }

        if ((int) $assignment->eval_id !== (int) $evaluation->eval_id) {
            throw new AuthorizationException('Assignment tidak cocok dengan assessment yang dipilih.');
        }

        $targetActivityIds = collect($activityIds)
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($targetActivityIds === []) {
            return 0;
        }

        $allowedObjectiveIds = $assignment->objectiveIds();

        $entries = SelfAssessmentEntry::query()
            ->where('assignment_id', $assignment->id)
            ->whereIn('activity_id', $targetActivityIds)
            ->get();

        if ($entries->isEmpty()) {
            return 0;
        }

        $activityObjectiveMap = $this->activityEvaluationService
            ->loadActivityObjectiveMap($entries->pluck('activity_id')->all());

        $evidenceMap = $this->activityEvaluationService->loadEvidenceMap($evaluation);
        // Preserve existing official Assessor notes; adopt Auditee notes when official notes are empty.
        $officialNotes = TrsActivityeval::query()
            ->where('eval_id', $evaluation->eval_id)
            ->whereIn('activity_id', $entries->pluck('activity_id')->all())
            ->pluck('notes', 'activity_id');
        $adoptedCount = 0;

        DB::transaction(function () use (
            $entries,
            $allowedObjectiveIds,
            $activityObjectiveMap,
            $evaluation,
            $evidenceMap,
            $officialNotes,
            $assessor,
            &$adoptedCount
        ): void {
            $now = now();

            foreach ($entries as $entry) {
                $objectiveId = strtoupper(trim((string) ($activityObjectiveMap[$entry->activity_id] ?? '')));
                if ($objectiveId === '' || ! in_array($objectiveId, $allowedObjectiveIds, true)) {
                    continue;
                }

                $officialNote = SelfAssessmentEntry::normalizeOptionalText($officialNotes[$entry->activity_id] ?? null);

                $this->activityEvaluationService->upsertSingleActivity(
                    $evaluation,
                    [
                        'activity_id' => $entry->activity_id,
                        'level_achieved' => $entry->level_achieved,
                        'evidence' => $entry->evidence,
                        'evidence_names' => $entry->evidence_names,
                        'notes' => $officialNote ?? $entry->normalizedNotes(),
                    ],
                    $activityObjectiveMap,
                    $evidenceMap
                );

                $entry->adopted_at = $now;
                $entry->adopted_by = $assessor->id;
                $entry->save();
                $adoptedCount++;
            }
        });

        if ($adoptedCount > 0) {
            $this->calculatedScores->updateCalculatedScores($evaluation->eval_id);
        }

        return $adoptedCount;
    }
}
