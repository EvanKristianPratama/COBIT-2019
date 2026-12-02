<?php

namespace App\Services\Assessment\Report;

use App\Models\MstEval;
use App\Models\User;
use App\Services\CobitRole\CobitRoleAccessService;

/**
 * Read-only result page: GAMO maturity per scope (spiderweb) plus the user's RACI per GAMO.
 */
class AssessmentResultService
{
    public function __construct(
        private readonly AssessmentReportService $assessmentReport,
        private readonly CobitRoleAccessService $cobitRoleAccess
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(MstEval $evaluation, User $user): array
    {
        $report = $this->assessmentReport->buildSingleAssessmentReport($evaluation);
        $isRaciScoped = $this->cobitRoleAccess->isRaciScoped($user);
        $objectiveRaci = $this->cobitRoleAccess->objectiveRaciFor($user);

        $scopes = $report['allScopes']
            ->map(fn ($scope): array => ['id' => $scope->id, 'name' => (string) $scope->nama_scope])
            ->values()
            ->all();

        $gamoRows = $report['objectives']
            ->map(function ($objective) use ($report, $scopes, $objectiveRaci, $isRaciScoped): array {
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
                    'can_open_detail' => ! $isRaciScoped || $raci !== null,
                ];
            })
            ->filter(fn (array $row): bool => collect($row['scores'])->contains(fn ($score): bool => $score !== null))
            ->values()
            ->all();

        return [
            'evaluation' => $evaluation,
            'scopes' => $scopes,
            'gamoRows' => $gamoRows,
            'targetMaturity' => $report['targetMaturity'],
            'isRaciScoped' => $isRaciScoped,
            'hasCobitRoles' => $this->cobitRoleAccess->roleIdsFor($user) !== [],
            'radar' => $this->radarData($scopes, $gamoRows),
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
