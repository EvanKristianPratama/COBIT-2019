<?php

namespace App\Services\Assessment\Report;

use App\Models\MstEval;
use App\Models\SelfAssessmentAssignment;
use App\Models\User;
use App\Services\Assessment\Access\AssessmentAccessService;
use App\Services\Assessment\Scoring\ObjectiveAssessmentService;
use App\Services\CobitRole\CobitRoleAccessService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only result page: GAMO maturity per scope (spiderweb) plus the user's RACI per GAMO,
 * alongside Self-Assessment results for the assigned GAMOs.
 */
class AssessmentResultService
{
    public function __construct(
        private readonly AssessmentReportService $assessmentReport,
        private readonly CobitRoleAccessService $cobitRoleAccess,
        private readonly ?AssessmentAccessService $assessmentAccess = null,
        private readonly ?ObjectiveAssessmentService $objectiveAssessment = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(MstEval $evaluation, User $user): array
    {
        $report = $this->assessmentReport->buildSingleAssessmentReport($evaluation);
        $objectiveRaci = $this->cobitRoleAccess->objectiveRaciFor($user);
        $assessmentAccess = $this->assessmentAccess ?? app(AssessmentAccessService::class);
        $canManageResult = $user->isAdmin() || $assessmentAccess->canManage($user, $evaluation);

        $scopes = $report['allScopes']
            ->map(fn ($scope): array => ['id' => $scope->id, 'name' => (string) $scope->nama_scope])
            ->values()
            ->all();

        $gamoRows = $report['objectives']
            ->map(function ($objective) use ($report, $scopes, $objectiveRaci): array {
                $objectiveId = $objective->objective_id;
                $raci = $objectiveRaci[$objectiveId] ?? null;

                return [
                    'objective_id' => $objectiveId,
                    'objective_name' => trim((string) $objective->objective, '" '),
                    'scores' => collect($scopes)
                        ->mapWithKeys(fn (array $scope): array => [
                            $scope['id'] => $report['scopeMaturityData'][$scope['id']][$objectiveId] ?? null,
                        ])
                        ->all(),
                    'target' => $report['targetCapabilityMap'][$objectiveId] ?? null,
                    'raci' => $raci,
                    'can_open_detail' => true,
                ];
            })
            ->filter(fn (array $row): bool => collect($row['scores'])->contains(fn ($score): bool => $score !== null))
            ->values()
            ->all();

        $selfAssessment = $this->buildSelfAssessmentSection(
            $evaluation,
            $user,
            $report['objectives'],
            $gamoRows,
            $report['targetCapabilityMap'] ?? [],
            $canManageResult
        );

        return [
            'evaluation' => $evaluation,
            'scopes' => $scopes,
            'gamoRows' => $gamoRows,
            'targetMaturity' => $report['targetMaturity'],
            'isRaciScoped' => false,
            'hasCobitRoles' => $this->cobitRoleAccess->roleIdsFor($user) !== [],
            'radar' => $this->radarData($scopes, $gamoRows),
            'canManageResult' => $canManageResult,
            'selfAssessment' => $selfAssessment,
        ];
    }

    /**
     * @param  Collection<int, object>  $objectives
     * @param  list<array<string, mixed>>  $gamoRows
     * @param  array<string, mixed>  $targetCapabilityMap
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     radar: array{labels: list<string>, datasets: list<array{label: string, data: list<float>}>},
     *     has_multiple_auditees: bool
     * }
     */
    private function buildSelfAssessmentSection(
        MstEval $evaluation,
        User $user,
        Collection $objectives,
        array $gamoRows,
        array $targetCapabilityMap,
        bool $canManage
    ): array {
        $empty = ['rows' => [], 'radar' => ['labels' => [], 'datasets' => []], 'has_multiple_auditees' => false];

        if (! Schema::hasTable('trs_self_assessment_assignments') || ! Schema::hasTable('trs_self_assessment_entries')) {
            return $empty;
        }

        $assignments = SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->when(! $canManage, fn ($query) => $query->where('user_id', $user->id))
            ->with(['user:id,name,email', 'gamos', 'entries'])
            ->orderBy('id')
            ->get();

        if ($assignments->isEmpty()) {
            return $empty;
        }

        $objectiveMap = $objectives->keyBy(fn ($obj): string => strtoupper(trim((string) $obj->objective_id)));
        $officialScoreMap = collect($gamoRows)->mapWithKeys(function (array $row): array {
            $scores = array_values(array_filter($row['scores'] ?? [], static fn ($score): bool => $score !== null));

            return [$row['objective_id'] => $scores !== [] ? max($scores) : null];
        });

        $objectiveAssessment = $this->objectiveAssessment ?? app(ObjectiveAssessmentService::class);
        $rows = [];
        $radarScoresByAssignment = [];
        $radarLabelSet = [];
        $isFinished = ($evaluation->status ?? '') === 'finished';

        foreach ($assignments as $assignment) {
            $entriesByActivity = $assignment->entries->keyBy('activity_id');
            $auditeeName = $assignment->user?->name ?? 'Auditee';
            $isOwnAssignment = (int) $assignment->user_id === (int) $user->id;

            foreach ($assignment->objectiveIds() as $objectiveId) {
                $objective = $objectiveMap->get($objectiveId);
                if (! $objective) {
                    continue;
                }

                $activityIds = collect($objective->practices ?? [])
                    ->flatMap(fn ($practice) => collect($practice->activities ?? [])->pluck('activity_id'))
                    ->map(fn ($id): int => (int) $id)
                    ->filter()
                    ->values();

                $filledActivities = $activityIds
                    ->filter(function (int $id) use ($entriesByActivity): bool {
                        $entry = $entriesByActivity->get($id);

                        return $entry !== null && (
                            $entry->level_achieved !== null
                            || trim((string) ($entry->evidence ?? '')) !== ''
                            || trim((string) ($entry->notes ?? '')) !== ''
                        );
                    })
                    ->count();

                $metrics = $objectiveAssessment->calculateObjectiveAssessmentMetrics($objective, $entriesByActivity);
                $level = (int) ($metrics['final_level'] ?? 0);

                $radarLabelSet[$objectiveId] = true;
                $radarScoresByAssignment[$assignment->id][$objectiveId] = (float) $level;

                $rows[] = [
                    'assignment_id' => (int) $assignment->id,
                    'auditee_name' => $auditeeName,
                    'status_label' => $isFinished ? 'Finish' : $assignment->statusLabel(),
                    'objective_id' => $objectiveId,
                    'objective_name' => trim((string) ($objective->objective ?? ''), '" '),
                    'filled_count' => $filledActivities,
                    'total_count' => $activityIds->count(),
                    'self_level' => $level,
                    'self_rating_string' => (string) ($metrics['rating_string'] ?? '0N'),
                    'official_level' => $officialScoreMap->get($objectiveId),
                    'target' => $targetCapabilityMap[$objectiveId] ?? null,
                    'action_url' => $isOwnAssignment
                        ? route('assessment.self-assessment.show', $evaluation->encrypted_id)
                        : ($canManage ? route('assessment.self-assessment.review', ['evalId' => $evaluation->encrypted_id, 'assignment_id' => $assignment->id]) : null),
                    'action_label' => $isOwnAssignment ? ($isFinished ? 'Lihat Jawaban' : 'Isi Self Assessment') : ($canManage ? 'Review' : null),
                ];
            }
        }

        $radarLabels = array_values(array_filter(
            $objectives->pluck('objective_id')->all(),
            static fn ($id): bool => isset($radarLabelSet[$id])
        ));

        $datasets = $assignments
            ->filter(fn (SelfAssessmentAssignment $a): bool => isset($radarScoresByAssignment[$a->id]))
            ->map(fn (SelfAssessmentAssignment $a): array => [
                'label' => $canManage ? ($a->user?->name ?? 'Auditee') : 'Self-Assessment',
                'data' => array_map(
                    fn (string $objId): float => (float) ($radarScoresByAssignment[$a->id][$objId] ?? 0.0),
                    $radarLabels
                ),
            ])
            ->values()
            ->all();

        return [
            'rows' => $rows,
            'radar' => [
                'labels' => $radarLabels,
                'datasets' => $datasets,
            ],
            'has_multiple_auditees' => $assignments->count() > 1,
        ];
    }

    /**
     * @param  list<array{id: int, name: string}>  $scopes
     * @param  list<array<string, mixed>>  $gamoRows
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<float>}>}
     */
    private function radarData(array $scopes, array $gamoRows): array
    {
        return [
            'labels' => array_column($gamoRows, 'objective_id'),
            'datasets' => array_map(fn (array $scope): array => [
                'label' => $scope['name'],
                'data' => array_map(fn (array $row): float => (float) ($row['scores'][$scope['id']] ?? 0), $gamoRows),
            ], $scopes),
        ];
    }
}
