<?php

namespace App\Services\Assessment\Scope;

use App\Models\MstEval;
use App\Models\MstObjective;
use App\Models\TrsEvalDetail;
use App\Models\TrsScoping;
use App\Services\Assessment\Scoring\CalculatedScoreService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AssessmentScopeService
{
    public function __construct(
        private readonly CalculatedScoreService $calculatedScores
    ) {
    }

    public function createInitialScope(MstEval $evaluation, array $selectedDomains, ?string $scopeName = null): ?TrsScoping
    {
        $domains = $this->normalizeDomains($selectedDomains);

        if ($domains === []) {
            return null;
        }

        return DB::transaction(function () use ($evaluation, $domains, $scopeName) {
            $scope = TrsScoping::firstOrCreate([
                'eval_id' => $evaluation->eval_id,
                'nama_scope' => $scopeName ?: 'Default',
            ]);

            TrsEvalDetail::where('scoping_id', $scope->id)->delete();
            $this->insertScopeDetails($evaluation->eval_id, $scope->id, $domains);

            return $scope;
        });
    }

    public function syncScope(MstEval $evaluation, array $selectedDomains, string $scopeName, ?int $scopeId = null, bool $isNew = false): TrsScoping
    {
        $domains = $this->normalizeDomains($selectedDomains);

        if ($domains === []) {
            throw new InvalidArgumentException('At least one scope objective is required.');
        }

        $scope = DB::transaction(function () use ($evaluation, $domains, $scopeName, $scopeId, $isNew) {
            if ($isNew) {
                $scope = TrsScoping::create([
                    'eval_id' => $evaluation->eval_id,
                    'nama_scope' => $scopeName,
                ]);
            } else {
                $scope = $scopeId
                    ? TrsScoping::where('id', $scopeId)->where('eval_id', $evaluation->eval_id)->first()
                    : TrsScoping::where('eval_id', $evaluation->eval_id)->first();

                if (! $scope) {
                    throw new InvalidArgumentException('Scope not found.');
                }

                $scope->update(['nama_scope' => $scopeName]);
                TrsEvalDetail::where('scoping_id', $scope->id)->delete();
            }

            $this->insertScopeDetails($evaluation->eval_id, $scope->id, $domains);

            return $scope;
        });

        $this->calculatedScores->updateCalculatedScores($evaluation->eval_id);

        return $scope;
    }

    public function deleteScope(TrsScoping $scope): void
    {
        DB::transaction(function () use ($scope) {
            TrsEvalDetail::where('scoping_id', $scope->id)->delete();
            $scope->delete();
        });

        $this->calculatedScores->updateCalculatedScores($scope->eval_id);
    }

    /**
     * @return array<int, array{name: string, domains: array<int, string>}>
     */
    public function buildScopeDetails(Collection $scopes): array
    {
        return $scopes->mapWithKeys(function (TrsScoping $scope) {
            return [$scope->id => [
                'name' => $scope->nama_scope,
                'domains' => TrsEvalDetail::where('scoping_id', $scope->id)->pluck('domain_id')->toArray(),
            ]];
        })->all();
    }

    /**
     * Scopes already defined on earlier assessments, offered as reusable choices when a new
     * assessment is created. Identical GAMO sets with the same name in one organization appear once.
     *
     * @param  array<int, int>  $evalIds
     * @return list<array{key: string, organization_id: int|null, nama_scope: string, gamos: list<string>, source: string}>
     */
    public function reusableScopes(array $evalIds): array
    {
        if ($evalIds === []) {
            return [];
        }

        $scopes = TrsScoping::query()
            ->join('mst_eval', 'mst_eval.eval_id', '=', 'trs_scoping.eval_id')
            ->whereIn('trs_scoping.eval_id', $evalIds)
            ->whereNull('mst_eval.deleted_at')
            ->orderByDesc('trs_scoping.updated_at')
            ->orderByDesc('trs_scoping.id')
            ->get([
                'trs_scoping.id',
                'trs_scoping.eval_id',
                'trs_scoping.nama_scope',
                'mst_eval.organization_id',
                'mst_eval.tahun',
            ]);

        if ($scopes->isEmpty()) {
            return [];
        }

        $domainsByScope = TrsEvalDetail::query()
            ->whereIn('scoping_id', $scopes->pluck('id'))
            ->get(['scoping_id', 'domain_id'])
            ->groupBy('scoping_id');

        $library = [];
        foreach ($scopes as $scope) {
            $gamos = $this->expandToGamos(
                ($domainsByScope[$scope->id] ?? collect())->pluck('domain_id')->all()
            );
            if ($gamos === []) {
                continue;
            }

            $name = trim((string) $scope->nama_scope) ?: 'Default';
            $key = implode('|', [(int) $scope->organization_id, mb_strtolower($name), implode(',', $gamos)]);
            if (isset($library[$key])) {
                continue;
            }

            $library[$key] = [
                'key' => md5($key),
                'organization_id' => $scope->organization_id !== null ? (int) $scope->organization_id : null,
                'nama_scope' => $name,
                'gamos' => $gamos,
                'source' => 'Eval #'.$scope->eval_id.($scope->tahun ? ' · '.$scope->tahun : ''),
            ];
        }

        return array_values($library);
    }

    /**
     * Scope rows store GAMO codes (EDM01) or whole domains (EDM); return sorted GAMO codes.
     *
     * @param  array<int, string|null>  $domains
     * @return list<string>
     */
    private function expandToGamos(array $domains): array
    {
        $codes = collect($domains)
            ->map(fn ($domain): string => strtoupper(trim((string) $domain)))
            ->filter();

        $wholeDomains = $codes->filter(fn (string $code): bool => preg_match('/^(EDM|APO|BAI|DSS|MEA)$/', $code) === 1);

        $expanded = $wholeDomains->isEmpty()
            ? collect()
            : MstObjective::query()
                ->where('focus_area_id', 1)
                ->where(function ($query) use ($wholeDomains): void {
                    foreach ($wholeDomains as $domain) {
                        $query->orWhere('objective_id', 'like', $domain.'%');
                    }
                })
                ->pluck('objective_id')
                ->map(fn ($id): string => strtoupper(trim((string) $id)));

        return $codes
            ->filter(fn (string $code): bool => preg_match('/^(EDM|APO|BAI|DSS|MEA)\d{2}$/', $code) === 1)
            ->merge($expanded)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function normalizeDomains(array $selectedDomains): array
    {
        return collect($selectedDomains)
            ->map(fn ($domain) => trim((string) $domain))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $domains
     */
    private function insertScopeDetails(int $evalId, int $scopeId, array $domains): void
    {
        $rows = array_map(function (string $domain) use ($evalId, $scopeId) {
            return [
                'eval_id' => $evalId,
                'scoping_id' => $scopeId,
                'domain_id' => $domain,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }, $domains);

        TrsEvalDetail::insert($rows);
    }
}
