<?php

namespace App\Services\Assessment\Objective;

class AssessmentObjectiveService
{
    /**
     * Helper: Get and sort objectives
     */
    public function getSortedObjectives(?int $focusAreaId = 1)
    {
        $objectives = \App\Models\MstObjective::where('focus_area_id', $focusAreaId ?: 1)
            ->with(['practices.activities'])->get();

        return $objectives->sortBy(fn ($obj) => self::domainSortKey($obj->objective_id))->values();
    }

    /**
     * Sort key that orders GAMOs EDM → APO → BAI → DSS → MEA, then by id.
     */
    public static function domainSortKey(string $objectiveId): string
    {
        $domainOrder = ['EDM' => 1, 'APO' => 2, 'BAI' => 3, 'DSS' => 4, 'MEA' => 5];
        $prefix = preg_replace('/[0-9]+/', '', $objectiveId);
        if (empty($prefix)) {
            $prefix = substr($objectiveId, 0, 3);
        }

        return sprintf('%02d_%s', $domainOrder[$prefix] ?? 99, $objectiveId);
    }
}
