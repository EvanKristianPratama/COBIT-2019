<?php

namespace App\Services\Assessment\Eval;

use App\Models\MstEval;
use App\Models\MstEvidence;
use App\Models\MstObjective;
use App\Models\TrsEvalDetail;
use App\Models\TrsScoping;
use App\Services\Assessment\Confirmation\AssessmentConfirmationService;
use App\Services\Assessment\Evidence\AssessmentEvidenceService;
use App\Services\Assessment\Scope\AssessmentScopeService;
use App\Services\Assessment\Scoring\MaturityScoreService;
use App\Services\Assessment\Target\TargetCapabilityService;
use Illuminate\Support\Facades\DB;

class AssessmentManagementService
{
    public function __construct(
        private readonly EvaluationReadService $evaluationReader,
        private readonly EvaluationWriteService $evaluationWriter,
        private readonly AssessmentDataConverter $dataConverter,
        private readonly MaturityScoreService $maturityScores,
        private readonly TargetCapabilityService $targetCapabilities,
        private readonly AssessmentScopeService $scopeService,
        private readonly ?AssessmentEvidenceService $evidenceService = null,
        private readonly ?AssessmentConfirmationService $confirmationService = null
    ) {
    }

    public function createAssessment(int $userId, array $attributes): MstEval
    {
        return DB::transaction(function () use ($userId, $attributes) {
            $evaluation = $this->evaluationWriter->createNewEvaluation(
                $userId,
                isset($attributes['organization_id']) ? (int) $attributes['organization_id'] : null
            );
            $evaluation->tahun = $attributes['tahun'] ?? date('Y');
            $evaluation->save();

            $this->scopeService->createInitialScope(
                $evaluation,
                $attributes['selected_gamos'] ?? [],
                $attributes['nama_scope'] ?? null
            );

            return $evaluation->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function buildShowData(MstEval $evaluation, ?int $activeScopeId = null): array
    {
        $allScopes = TrsScoping::where('eval_id', $evaluation->eval_id)->get();
        $activeScope = $activeScopeId ? $allScopes->firstWhere('id', $activeScopeId) : $allScopes->first();

        $selectedDomains = $activeScope
            ? TrsEvalDetail::where('scoping_id', $activeScope->id)->pluck('domain_id')->unique()->toArray()
            : TrsEvalDetail::whereIn('scoping_id', $allScopes->pluck('id'))->pluck('domain_id')->unique()->toArray();

        $focusAreaId = $evaluation->focus_area_id ?: 1;

        $objectivesQuery = MstObjective::where('focus_area_id', $focusAreaId)
            ->with(['practices.activities', 'practices.infoflowoutput']);

        if ($selectedDomains !== []) {
            $objectivesQuery->where(function ($query) use ($selectedDomains) {
                foreach ($selectedDomains as $domain) {
                    $domain = trim((string) $domain);
                    if ($domain !== '') {
                        if (in_array(strtoupper($domain), ['EDM', 'APO', 'BAI', 'DSS', 'MEA'])) {
                            $query->orWhere('objective_id', 'like', $domain . '%');
                        } else {
                            $query->orWhere('objective_id', $domain);
                        }
                    }
                }
            });
        }

        $evidenceService = $this->evidenceService ?? app(AssessmentEvidenceService::class);
        $evidences = $evidenceService->getAvailableEvidencesForEvaluation($evaluation)
            ->map(fn (MstEvidence $evidence): array => $evidenceService->formatEvidencePayload($evidence))
            ->values();

        return [
            'objectives' => $objectivesQuery->get(),
            'allObjectives' => MstObjective::where('focus_area_id', $focusAreaId)->get(),
            'evalId' => $evaluation->eval_id,
            'evaluation' => $evaluation,
            'evidences' => $evidences,
            'targetCapabilityMap' => $this->targetCapabilities->fetchTargetCapabilities($evaluation),
            'allScopes' => $allScopes,
            'activeScope' => $activeScope,
            'scopeDetails' => $this->scopeService->buildScopeDetails($allScopes),
            'selectedDomains' => $selectedDomains,
            'evidenceSuggestUrl' => route('assessment.evidence.suggest-gamo', $evaluation->encrypted_id),
            'assessmentEvidenceStoreUrl' => route('assessment.evidence.store', $evaluation->encrypted_id),
        ];
    }

    public function saveAssessment(MstEval $evaluation, array $payload): MstEval
    {
        $data = $this->dataConverter->convertAssessmentData($payload);
        $data['user_id'] = $evaluation->user_id;
        $data['organization_id'] = $evaluation->organization_id;
        $data['eval_id'] = $evaluation->eval_id;

        return $this->evaluationWriter->saveEvaluation($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function loadAssessment(MstEval $evaluation): array
    {
        $data = $this->evaluationReader->loadEvaluation($evaluation->eval_id);

        $notes = [];
        $evidence = [];
        foreach ($data['activity_evaluations'] as $activityId => $activityData) {
            $notes[$activityId] = $activityData['notes'];
            $evidence[$activityId] = $activityData['evidence'];
        }

        return [
            'eval_id' => $data['eval_id'],
            'assessmentData' => [],
            'notes' => $notes,
            'evidence' => $evidence,
            'activityData' => $data['activity_evaluations'],
        ];
    }

    public function finish(MstEval $evaluation): void
    {
        $evaluation->status = 'finished';
        $evaluation->save();

        ($this->confirmationService ?? app(AssessmentConfirmationService::class))
            ->openSessionOnFinish($evaluation);
    }

    public function unlock(MstEval $evaluation): void
    {
        $evaluation->status = 'in_progress';
        $evaluation->save();

        ($this->confirmationService ?? app(AssessmentConfirmationService::class))
            ->pauseSessionOnUnlock($evaluation);
    }

    public function delete(MstEval $evaluation): void
    {
        $this->evaluationWriter->deleteEvaluation($evaluation->eval_id);
    }

    public function getMaturityScore(?MstEval $evaluation): float
    {
        if (! $evaluation) {
            return 0.0;
        }

        return round($this->maturityScores->calculateMaturityScore($evaluation->eval_id), 2);
    }
}
