<?php

namespace App\Services\Assessment\Eval;

use App\Models\MstActivities;
use App\Models\MstEval;
use App\Models\MstEvidence;
use App\Models\TrsActivityeval;
use App\Models\TrsSummaryActivity;
use App\Models\TrsSummaryReport;

use Illuminate\Support\Collection;

class ActivityEvaluationService
{
    public function sync(MstEval $evaluation, array $activityEvaluations): void
    {
        // Get all activity IDs from the request
        $incomingActivityIds = collect($activityEvaluations)->pluck('activity_id')->toArray();

        $activityObjectiveMap = $this->loadActivityObjectiveMap($incomingActivityIds);
        $evidenceMap = $this->loadEvidenceMap($evaluation);

        // Delete activities that are not in the incoming data (completely removed from form)
        $this->purgeActivityEvaluations(
            TrsActivityeval::withTrashed()
                ->where('eval_id', $evaluation->eval_id)
                ->whereNotIn('activity_id', $incomingActivityIds)
        );

        foreach ($activityEvaluations as $activityData) {
            $this->upsertSingleActivity($evaluation, $activityData, $activityObjectiveMap, $evidenceMap);
        }
    }

    /**
     * Upsert one activity evaluation and synchronize its summary evidence links without purging other activities.
     *
     * @param  array<string, mixed>  $activityData
     */
    public function upsertSingleActivity(
        MstEval $evaluation,
        array $activityData,
        ?Collection $activityObjectiveMap = null,
        ?Collection $evidenceMap = null
    ): TrsActivityeval {
        $activityId = (int) $activityData['activity_id'];
        $activityObjectiveMap ??= $this->loadActivityObjectiveMap([$activityId]);
        $evidenceMap ??= $this->loadEvidenceMap($evaluation);

        // Always save or update the activity, even if rated as 'N'
        // This preserves evidence and notes when levels are changed
        $activityEval = TrsActivityeval::updateOrCreate(
            [
                'eval_id' => $evaluation->eval_id,
                'activity_id' => $activityId,
            ],
            [
                'level_achieved' => $activityData['level_achieved'],
                'evidence' => $activityData['evidence'] ?? null,
                'notes' => $activityData['notes'] ?? null,
            ]
        );

        $objectiveId = $activityObjectiveMap[$activityId] ?? null;

        if ($objectiveId) {
            $summaryReport = TrsSummaryReport::firstOrCreate([
                'eval_id' => $evaluation->eval_id,
                'objective_id' => $objectiveId,
            ]);

            TrsSummaryActivity::where('activityeval_id', $activityEval->id)->delete();

            if (! empty($activityData['evidence'])) {
                if (! empty($activityData['evidence_names']) && is_array($activityData['evidence_names'])) {
                    $files = $activityData['evidence_names'];
                } else {
                    $files = preg_split('/\r\n|\r|\n/', (string) $activityData['evidence']);
                }

                foreach ($files as $file) {
                    $filename = trim((string) $file);
                    if ($filename === '') {
                        continue;
                    }

                    $normalizedName = strtolower($filename);
                    $evidenceId = $evidenceMap[$normalizedName] ?? null;

                    TrsSummaryActivity::create([
                        'summary_id' => $summaryReport->id,
                        'activityeval_id' => $activityEval->id,
                        'evidence_id' => $evidenceId,
                        'miss_evidence' => $evidenceId === null ? $filename : null,
                    ]);
                }
            }
        }

        return $activityEval;
    }

    /**
     * @param  array<int, int|string>  $activityIds
     */
    public function loadActivityObjectiveMap(array $activityIds): Collection
    {
        if ($activityIds === []) {
            return collect();
        }

        return MstActivities::with('practice')
            ->whereIn('activity_id', $activityIds)
            ->get()
            ->mapWithKeys(fn ($act) => [$act->activity_id => $act->practice->objective_id ?? null]);
    }

    public function loadEvidenceMap(MstEval $evaluation): Collection
    {
        $organizationId = $evaluation->organization_id
            ?: \App\Models\User::where('id', $evaluation->user_id)->value('organization_id');

        return MstEvidence::query()
            ->where(function ($query) use ($evaluation, $organizationId): void {
                $query->where('eval_id', $evaluation->eval_id);
                if ($organizationId) {
                    $query->orWhere(function ($companyQuery) use ($organizationId): void {
                        $companyQuery->whereNull('eval_id')
                            ->where('organization_id', (int) $organizationId);
                    });
                }
            })
            // Put company-level rows first so assessment-specific rows override on duplicate title.
            ->orderByRaw('CASE WHEN eval_id IS NULL THEN 0 ELSE 1 END')
            ->get()
            ->mapWithKeys(fn ($item) => [strtolower(trim($item->judul_dokumen)) => $item->id]);
    }

    public function purgeActivityEvaluations($query): void
    {
        $activityEvalIds = (clone $query)->pluck('id');

        if ($activityEvalIds->isEmpty()) {
            return;
        }

        TrsSummaryActivity::whereIn('activityeval_id', $activityEvalIds)->delete();
        $query->forceDelete();
    }
}
