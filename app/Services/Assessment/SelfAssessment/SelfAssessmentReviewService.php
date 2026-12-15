<?php

namespace App\Services\Assessment\SelfAssessment;

use App\Models\MstEval;
use App\Models\MstObjective;
use App\Models\SelfAssessmentAssignment;
use App\Models\SelfAssessmentEntry;
use App\Models\TrsActivityeval;
use App\Models\TrsEvalDetail;
use App\Models\TrsScoping;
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
     * @param  Collection<int, MstObjective>|null  $scopeObjectives
     * @return array{
     *     auditees: list<array<string, mixed>>,
     *     answers: array<int, list<array<string, mixed>>>,
     *     assigned_gamos: list<string>,
     *     gamo_scores: array<string, list<array<string, mixed>>>,
     *     gamo_matrix: array{
     *         users: list<array<string, mixed>>,
     *         rows: list<array<string, mixed>>,
     *         total_gamos: int,
     *         covered_gamos: int,
     *         completed_gamos: int,
     *         uncovered_gamos: int
     *     }
     * }
     */
    public function buildAnswerBoard(MstEval $evaluation, ?Collection $scopeObjectives = null): array
    {
        return $this->buildProgressBoard(
            evaluation: $evaluation,
            scopeObjectives: $scopeObjectives,
            currentUser: null,
            includeAnswers: true,
            includeScores: true,
            includeEmails: true
        );
    }

    /**
     * Read-only peer progress board (Per Auditee & Matriks GAMO x User) for Auditee Self-Assessment mode.
     * Excludes emails, capability scores, raw activity ratings, evidence, and notes.
     *
     * @param  Collection<int, MstObjective>|null  $scopeObjectives
     * @return array{
     *     auditees: list<array<string, mixed>>,
     *     answers: array<int, list<array<string, mixed>>>,
     *     assigned_gamos: list<string>,
     *     gamo_scores: array<string, list<array<string, mixed>>>,
     *     gamo_matrix: array{
     *         users: list<array<string, mixed>>,
     *         rows: list<array<string, mixed>>,
     *         total_gamos: int,
     *         covered_gamos: int,
     *         completed_gamos: int,
     *         uncovered_gamos: int
     *     }
     * }
     */
    public function buildPeerProgressBoard(MstEval $evaluation, User $currentUser, ?Collection $scopeObjectives = null): array
    {
        return $this->buildProgressBoard(
            evaluation: $evaluation,
            scopeObjectives: $scopeObjectives,
            currentUser: $currentUser,
            includeAnswers: false,
            includeScores: false,
            includeEmails: false
        );
    }

    /**
     * Shared builder for Assessor answer board and Auditee read-only peer progress board.
     *
     * @param  Collection<int, MstObjective>|null  $scopeObjectives
     * @return array{
     *     auditees: list<array<string, mixed>>,
     *     answers: array<int, list<array<string, mixed>>>,
     *     assigned_gamos: list<string>,
     *     gamo_scores: array<string, list<array<string, mixed>>>,
     *     gamo_matrix: array{
     *         users: list<array<string, mixed>>,
     *         rows: list<array<string, mixed>>,
     *         total_gamos: int,
     *         covered_gamos: int,
     *         completed_gamos: int,
     *         uncovered_gamos: int
     *     }
     * }
     */
    private function buildProgressBoard(
        MstEval $evaluation,
        ?Collection $scopeObjectives,
        ?User $currentUser,
        bool $includeAnswers,
        bool $includeScores,
        bool $includeEmails
    ): array {
        $userColumns = $includeEmails ? 'user:id,name,email' : 'user:id,name';

        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->with([$userColumns, 'gamos', 'entries'])
            ->orderBy('id')
            ->get();

        if ($assignments->isEmpty()) {
            return [
                'auditees' => [],
                'answers' => [],
                'assigned_gamos' => [],
                'gamo_scores' => [],
                'gamo_matrix' => [
                    'users' => [],
                    'rows' => [],
                    'total_gamos' => 0,
                    'covered_gamos' => 0,
                    'completed_gamos' => 0,
                    'uncovered_gamos' => 0,
                ],
            ];
        }

        $assignedGamos = $assignments
            ->flatMap(fn (SelfAssessmentAssignment $assignment): array => $assignment->objectiveIds())
            ->unique()
            ->sort()
            ->values()
            ->all();

        $focusAreaId = (int) ($evaluation->focus_area_id ?: 1);
        $matrixObjectives = $scopeObjectives !== null
            ? $scopeObjectives->values()
            : $this->resolveScopeObjectives($evaluation, $focusAreaId);
        $matrixObjectives = $this->sortObjectivesInCobitOrder($matrixObjectives);

        $objectivesById = $matrixObjectives->keyBy(
            fn (MstObjective $objective): string => strtoupper(trim((string) $objective->objective_id))
        );

        $missingAssignedGamos = array_values(array_diff($assignedGamos, $objectivesById->keys()->all()));
        if ($missingAssignedGamos !== []) {
            $extraObjectives = MstObjective::query()
                ->where('focus_area_id', $focusAreaId)
                ->whereIn('objective_id', $missingAssignedGamos)
                ->with('practices.activities')
                ->get()
                ->keyBy(fn (MstObjective $objective): string => strtoupper(trim((string) $objective->objective_id)));
            $objectivesById = $objectivesById->merge($extraObjectives);
        }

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

                if ($entry->level_achieved !== null) {
                    $ratedCount++;
                }

                if (! $includeAnswers) {
                    continue;
                }

                $evidenceNames = $entry->normalizedEvidenceNames();
                $noteText = $entry->normalizedNotes();
                if ($entry->level_achieved === null && $evidenceNames === [] && $noteText === null) {
                    continue;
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
                    $fallbackStatus = $this->resolveBoardGamoStatus($isSubmitted, 0);
                    $gamoProgress[$objectiveId] = [
                        'objective_id' => $objectiveId,
                        'unlocked_rated_count' => 0,
                        'unlocked_total_activities' => 0,
                        'total_activities' => 0,
                        'percent' => 0,
                        'status' => $fallbackStatus,
                        'status_label' => $this->resolveBoardGamoStatusLabel($fallbackStatus),
                        'unlocked_levels' => [],
                    ];
                    continue;
                }

                $progress = $objectiveAssessment->calculateUnlockedProgress($objective, $entriesByActivity);
                $boardStatus = $this->resolveBoardGamoStatus(
                    $isSubmitted,
                    (int) ($progress['unlocked_rated_count'] ?? 0)
                );
                $progress['status'] = $boardStatus;
                $progress['status_label'] = $this->resolveBoardGamoStatusLabel($boardStatus);
                $gamoProgress[$objectiveId] = $progress;
                $unlockedRatedTotal += $progress['unlocked_rated_count'];
                $unlockedActivitiesTotal += $progress['unlocked_total_activities'];

                if ($includeScores) {
                    $scoreRow = $this->buildGamoScoreRow(
                        $index,
                        $userName,
                        $assignment,
                        $objective,
                        $activityIdsByObjective[$objectiveId] ?? [],
                        $entriesByActivity,
                        $objectiveAssessment
                    );
                    $gamoScores[$objectiveId][] = $scoreRow;
                    $gamoProgress[$objectiveId]['rating_string'] = $scoreRow['rating_string'];
                    $gamoProgress[$objectiveId]['capability_level'] = $scoreRow['level'];
                    $gamoProgress[$objectiveId]['value_label'] = $scoreRow['value_label'];
                    $gamoProgress[$objectiveId]['value_numeric'] = (float) $scoreRow['value_label'];
                    $gamoProgress[$objectiveId]['user_name'] = $userName;
                }
            }

            $auditees[] = [
                'assignment_id' => (int) $assignment->id,
                'auditee_index' => $index,
                'is_current_user' => $currentUser !== null && (int) $assignment->user_id === (int) $currentUser->id,
                'is_submitted' => $isSubmitted,
                'name' => $userName,
                'initials' => $this->initials($userName),
                'email' => $includeEmails ? ($assignment->user?->email ?? '-') : null,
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
            'gamo_matrix' => $this->buildGamoMatrix($matrixObjectives, $auditees, $includeAnswers, $includeScores),
        ];
    }

    /**
     * Resolve scope objectives for an evaluation when caller did not pre-load them.
     *
     * @return Collection<int, MstObjective>
     */
    private function resolveScopeObjectives(MstEval $evaluation, int $focusAreaId): Collection
    {
        $allScopes = TrsScoping::query()
            ->where('eval_id', $evaluation->eval_id)
            ->orderBy('id')
            ->get();

        $activeScope = $allScopes->first();
        $selectedDomains = $activeScope
            ? TrsEvalDetail::query()->where('scoping_id', $activeScope->id)->pluck('domain_id')->unique()->all()
            : TrsEvalDetail::query()->whereIn('scoping_id', $allScopes->pluck('id'))->pluck('domain_id')->unique()->all();

        $query = MstObjective::query()
            ->where('focus_area_id', $focusAreaId)
            ->with(['practices.activities']);

        if ($selectedDomains !== []) {
            $query->where(function ($builder) use ($selectedDomains): void {
                foreach ($selectedDomains as $domain) {
                    $domain = trim((string) $domain);
                    if ($domain === '') {
                        continue;
                    }
                    if (in_array(strtoupper($domain), ['EDM', 'APO', 'BAI', 'DSS', 'MEA'], true)) {
                        $builder->orWhere('objective_id', 'like', $domain.'%');
                    } else {
                        $builder->orWhere('objective_id', $domain);
                    }
                }
            });
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, MstObjective>  $objectives
     * @return Collection<int, MstObjective>
     */
    private function sortObjectivesInCobitOrder(Collection $objectives): Collection
    {
        $domainOrder = ['EDM' => 1, 'APO' => 2, 'BAI' => 3, 'DSS' => 4, 'MEA' => 5];

        return $objectives
            ->sortBy(function (MstObjective $objective) use ($domainOrder): string {
                $id = strtoupper(trim((string) $objective->objective_id));
                $domain = preg_replace('/\d+/', '', $id) ?: $id;
                $rank = $domainOrder[$domain] ?? 99;

                return sprintf('%02d_%s', $rank, $id);
            }, SORT_NATURAL)
            ->values();
    }

    /**
     * Build a GAMO x User matrix covering every GAMO in the active assessment scope.
     *
     * @param  Collection<int, MstObjective>  $matrixObjectives
     * @param  list<array<string, mixed>>  $auditees
     * @return array{
     *     users: list<array<string, mixed>>,
     *     rows: list<array<string, mixed>>,
     *     total_gamos: int,
     *     covered_gamos: int,
     *     completed_gamos: int,
     *     uncovered_gamos: int,
     *     all_avg_level: float|null,
     *     all_avg_level_label: string|null,
     *     all_rated_gamos_count: int
     * }
     */
    private function buildGamoMatrix(
        Collection $matrixObjectives,
        array $auditees,
        bool $includeObjectiveNames = true,
        bool $includeScores = false
    ): array {
        $userCompletedCounts = [];
        $userAssignedCounts = [];
        foreach ($auditees as $auditee) {
            $assignmentId = (int) $auditee['assignment_id'];
            $userCompletedCounts[$assignmentId] = 0;
            $userAssignedCounts[$assignmentId] = 0;
        }

        $rows = [];
        $coveredGamos = 0;
        $completedGamos = 0;
        $uncoveredGamos = 0;
        $sumMaxLevels = 0;
        $ratedGamosCount = 0;

        foreach ($matrixObjectives as $objective) {
            $objectiveId = strtoupper(trim((string) $objective->objective_id));
            $objectiveName = $includeObjectiveNames
                ? trim((string) ($objective->objective ?? ''), '" ')
                : '';

            $cells = [];
            $completedCount = 0;
            $inProgressCount = 0;
            $notStartedCount = 0;
            $assignedCount = 0;

            foreach ($auditees as $auditee) {
                $assignmentId = (int) $auditee['assignment_id'];
                $isAssigned = in_array($objectiveId, $auditee['objective_ids'] ?? [], true);

                if (! $isAssigned) {
                    $cells[$assignmentId] = [
                        'assigned' => false,
                        'status' => 'unassigned',
                        'status_label' => 'Tidak Ditugaskan',
                        'rated_count' => 0,
                        'total_activities' => 0,
                        'percent' => 0,
                        'unlocked_levels' => [],
                        'rating_string' => null,
                    ];
                    continue;
                }

                $assignedCount++;
                $userAssignedCounts[$assignmentId]++;
                $stat = $auditee['gamo_progress'][$objectiveId] ?? [
                    'unlocked_rated_count' => 0,
                    'unlocked_total_activities' => 0,
                    'percent' => 0,
                    'status' => 'not_started',
                    'status_label' => 'Belum Dinilai',
                    'unlocked_levels' => [],
                ];

                $status = (string) ($stat['status'] ?? 'not_started');
                if ($status === 'complete') {
                    $completedCount++;
                    $userCompletedCounts[$assignmentId]++;
                } elseif ($status === 'in_progress') {
                    $inProgressCount++;
                } else {
                    $notStartedCount++;
                }

                $cells[$assignmentId] = [
                    'assigned' => true,
                    'status' => $status,
                    'status_label' => (string) ($stat['status_label'] ?? 'Belum Dinilai'),
                    'rated_count' => (int) ($stat['unlocked_rated_count'] ?? 0),
                    'total_activities' => (int) ($stat['unlocked_total_activities'] ?? 0),
                    'percent' => (int) ($stat['percent'] ?? 0),
                    'unlocked_levels' => $stat['unlocked_levels'] ?? [],
                    'rating_string' => $stat['rating_string'] ?? null,
                ];
            }

            if ($assignedCount > 0) {
                $coveredGamos++;
            } else {
                $uncoveredGamos++;
            }
            if ($completedCount > 0) {
                $completedGamos++;
            }

            $allSummary = null;
            if ($includeScores) {
                $allSummary = $this->summarizeRowHighestAndRange($auditees, $objectiveId, $assignedCount);
                $sumMaxLevels += (int) $allSummary['max_level'];
                if ($allSummary['has_rated']) {
                    $ratedGamosCount++;
                }
            }

            $rows[] = [
                'objective_id' => $objectiveId,
                'objective_name' => $objectiveName,
                'cells' => $cells,
                'all_summary' => $allSummary,
                'completed_count' => $completedCount,
                'in_progress_count' => $inProgressCount,
                'not_started_count' => $notStartedCount,
                'assigned_count' => $assignedCount,
            ];
        }

        $users = array_map(function (array $auditee) use ($userCompletedCounts, $userAssignedCounts): array {
            $assignmentId = (int) $auditee['assignment_id'];

            return [
                'assignment_id' => $assignmentId,
                'auditee_index' => $auditee['auditee_index'],
                'is_current_user' => (bool) ($auditee['is_current_user'] ?? false),
                'name' => $auditee['name'],
                'initials' => $auditee['initials'],
                'email' => $auditee['email'],
                'completed_gamos_count' => $userCompletedCounts[$assignmentId] ?? 0,
                'assigned_gamos_count' => $userAssignedCounts[$assignmentId] ?? 0,
            ];
        }, $auditees);

        $totalGamos = count($rows);
        $allAvgLevel = ($includeScores && $totalGamos > 0)
            ? round($sumMaxLevels / $totalGamos, 2)
            : ($includeScores ? 0.0 : null);

        return [
            'users' => $users,
            'rows' => $rows,
            'total_gamos' => $totalGamos,
            'covered_gamos' => $coveredGamos,
            'completed_gamos' => $completedGamos,
            'uncovered_gamos' => $uncoveredGamos,
            'all_avg_level' => $allAvgLevel,
            'all_avg_level_label' => $allAvgLevel !== null ? number_format($allAvgLevel, 2, '.', '') : null,
            'all_rated_gamos_count' => $includeScores ? $ratedGamosCount : 0,
        ];
    }

    /**
     * Summarize highest score and min-max range across rated auditees for one GAMO row.
     *
     * @param  list<array<string, mixed>>  $auditees
     * @return array{
     *     has_rated: bool,
     *     rated_respondents_count: int,
     *     assigned_count: int,
     *     max_level: int,
     *     max_value_label: string,
     *     max_rating_string: string,
     *     max_user_name: string|null,
     *     min_level: int,
     *     min_value_label: string,
     *     min_rating_string: string,
     *     min_user_name: string|null,
     *     has_range: bool
     * }
     */
    private function summarizeRowHighestAndRange(array $auditees, string $objectiveId, int $assignedCount): array
    {
        $ratedCandidates = [];
        foreach ($auditees as $auditee) {
            if (! in_array($objectiveId, $auditee['objective_ids'] ?? [], true)) {
                continue;
            }
            $stat = $auditee['gamo_progress'][$objectiveId] ?? null;
            if (! is_array($stat) || (int) ($stat['unlocked_rated_count'] ?? 0) <= 0) {
                continue;
            }

            $ratedCandidates[] = [
                'level' => (int) ($stat['capability_level'] ?? 0),
                'value_numeric' => (float) ($stat['value_numeric'] ?? 0.0),
                'value_label' => (string) ($stat['value_label'] ?? '0.00'),
                'rating_string' => (string) ($stat['rating_string'] ?? '0N'),
                'rated_count' => (int) ($stat['unlocked_rated_count'] ?? 0),
                'user_name' => (string) ($stat['user_name'] ?? $auditee['name'] ?? 'Auditee'),
            ];
        }

        if ($ratedCandidates === []) {
            return [
                'has_rated' => false,
                'rated_respondents_count' => 0,
                'assigned_count' => $assignedCount,
                'max_level' => 0,
                'max_value_label' => '0.00',
                'max_rating_string' => '0N',
                'max_user_name' => null,
                'min_level' => 0,
                'min_value_label' => '0.00',
                'min_rating_string' => '0N',
                'min_user_name' => null,
                'has_range' => false,
            ];
        }

        usort($ratedCandidates, static function (array $a, array $b): int {
            return [$a['level'], $a['value_numeric'], $a['rated_count']]
                <=> [$b['level'], $b['value_numeric'], $b['rated_count']];
        });

        $min = $ratedCandidates[0];
        $max = $ratedCandidates[count($ratedCandidates) - 1];
        $hasRange = count($ratedCandidates) > 1
            && ($min['level'] !== $max['level'] || $min['rating_string'] !== $max['rating_string']);

        return [
            'has_rated' => true,
            'rated_respondents_count' => count($ratedCandidates),
            'assigned_count' => $assignedCount,
            'max_level' => $max['level'],
            'max_value_label' => $max['value_label'],
            'max_rating_string' => $max['rating_string'],
            'max_user_name' => $max['user_name'],
            'min_level' => $min['level'],
            'min_value_label' => $min['value_label'],
            'min_rating_string' => $min['rating_string'],
            'min_user_name' => $min['user_name'],
            'has_range' => $hasRange,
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

    private function resolveBoardGamoStatus(bool $isSubmitted, int $ratedCount): string
    {
        if ($isSubmitted) {
            return 'complete';
        }

        return $ratedCount > 0 ? 'in_progress' : 'not_started';
    }

    private function resolveBoardGamoStatusLabel(string $boardStatus): string
    {
        return match ($boardStatus) {
            'complete' => 'Submitted',
            'in_progress' => 'Draft',
            default => 'Belum Dinilai',
        };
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
