<?php

namespace App\Services\Assessment\SelfAssessment;

use App\Models\MstActivities;
use App\Models\MstEval;
use App\Models\MstObjective;
use App\Models\SelfAssessmentAssignment;
use App\Models\SelfAssessmentEntry;
use App\Models\TrsActivityeval;
use App\Models\User;
use App\Services\Assessment\Eval\ActivityEvaluationService;
use App\Services\Assessment\Scoring\CalculatedScoreService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SelfAssessmentReviewService
{
    public function __construct(
        private readonly ActivityEvaluationService $activityEvaluationService,
        private readonly CalculatedScoreService $calculatedScores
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

        return [
            'evaluation' => $evaluation,
            'assignments' => $assignments,
            'selectedAssignment' => $selectedAssignment,
            'comparisonGroups' => $comparisonGroups,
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
     *     assigned_gamos: list<string>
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
            return ['auditees' => [], 'answers' => [], 'assigned_gamos' => []];
        }

        $assignedGamos = $assignments
            ->flatMap(fn (SelfAssessmentAssignment $assignment): array => $assignment->objectiveIds())
            ->unique()
            ->sort()
            ->values()
            ->all();

        $activityObjectiveMap = MstActivities::query()
            ->join('mst_practice', 'mst_activities.practice_id', '=', 'mst_practice.practice_id')
            ->whereIn('mst_practice.objective_id', $assignedGamos)
            ->pluck('mst_practice.objective_id', 'mst_activities.activity_id')
            ->map(fn ($objectiveId): string => strtoupper(trim((string) $objectiveId)));

        $activityTotals = $activityObjectiveMap->countBy();

        $auditees = [];
        $answers = [];

        foreach ($assignments->values() as $index => $assignment) {
            $allowedObjectiveIds = $assignment->objectiveIds();
            $isSubmitted = $assignment->status === SelfAssessmentAssignment::STATUS_SUBMITTED;
            $ratedCount = 0;

            foreach ($assignment->entries as $entry) {
                $objectiveId = $activityObjectiveMap->get($entry->activity_id);
                if ($objectiveId === null || ! in_array($objectiveId, $allowedObjectiveIds, true)) {
                    continue;
                }

                $evidenceNames = $this->entryEvidenceNames($entry);
                if ($entry->level_achieved === null && $evidenceNames === []) {
                    continue;
                }

                if ($entry->level_achieved !== null) {
                    $ratedCount++;
                }

                $answers[(int) $entry->activity_id][] = [
                    'assignment_id' => (int) $assignment->id,
                    'auditee_index' => $index,
                    'user_name' => $assignment->user?->name ?? 'Auditee',
                    'level' => $entry->level_achieved,
                    'evidence' => $evidenceNames,
                    'submitted' => $isSubmitted,
                    'adopted' => $entry->adopted_at !== null,
                ];
            }

            $userName = $assignment->user?->name ?? 'Auditee';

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
                    ->sum(fn (string $objectiveId): int => (int) ($activityTotals[$objectiveId] ?? 0)),
            ];
        }

        return [
            'auditees' => $auditees,
            'answers' => $answers,
            'assigned_gamos' => $assignedGamos,
        ];
    }

    /**
     * @return list<string>
     */
    private function entryEvidenceNames(SelfAssessmentEntry $entry): array
    {
        $names = is_array($entry->evidence_names) && $entry->evidence_names !== []
            ? $entry->evidence_names
            : preg_split('/\r\n|\r|\n/', (string) $entry->evidence);

        return collect($names)
            ->map(fn ($name): string => trim((string) $name))
            ->filter()
            ->unique()
            ->values()
            ->all();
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

        $activityObjectiveMap = MstActivities::query()
            ->join('mst_practice', 'mst_activities.practice_id', '=', 'mst_practice.practice_id')
            ->whereIn('mst_activities.activity_id', $entries->pluck('activity_id')->all())
            ->pluck('mst_practice.objective_id', 'mst_activities.activity_id');

        $evidenceMap = $this->activityEvaluationService->loadEvidenceMap($evaluation);
        // Adoption copies rating and evidence only; the Assessor's official notes are kept.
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

                $this->activityEvaluationService->upsertSingleActivity(
                    $evaluation,
                    [
                        'activity_id' => $entry->activity_id,
                        'level_achieved' => $entry->level_achieved,
                        'evidence' => $entry->evidence,
                        'evidence_names' => $entry->evidence_names,
                        'notes' => $officialNotes[$entry->activity_id] ?? null,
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
