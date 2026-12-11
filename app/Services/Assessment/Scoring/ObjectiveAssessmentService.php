<?php

namespace App\Services\Assessment\Scoring;

class ObjectiveAssessmentService
{
    public function __construct(
        private readonly AssessmentRatingService $ratingService
    ) {}

    /**
     * Helper: Calculate maturity for a single objective
     */
    public function calculateObjectiveMaturity($obj, $activityData)
    {
        return $this->calculateObjectiveAssessmentMetrics($obj, $activityData)['final_level'];
    }

    /**
     * Group unique activities of an objective by COBIT capability level (2..5).
     *
     * @return array{activities_by_level: array<int, list<object>>, levels_found: list<int>}
     */
    private function groupActivitiesByLevel($obj): array
    {
        $activitiesByLevel = [2 => [], 3 => [], 4 => [], 5 => []];
        $allLevelsFound = [];
        $seenActivityIds = [];

        foreach ($obj->practices as $p) {
            if (! $p->activities) {
                continue;
            }
            foreach ($p->activities as $a) {
                $activityId = (int) ($a->activity_id ?? 0);
                if ($activityId > 0 && isset($seenActivityIds[$activityId])) {
                    continue;
                }
                $lvl = (int) ($a->capability_lvl ?? $a->capability_level ?? 0);
                if ($lvl >= 2 && $lvl <= 5) {
                    if ($activityId > 0) {
                        $seenActivityIds[$activityId] = true;
                    }
                    $activitiesByLevel[$lvl][] = $a;
                    $allLevelsFound[] = $lvl;
                }
            }
        }

        return [
            'activities_by_level' => $activitiesByLevel,
            'levels_found' => array_values(array_unique($allLevelsFound)),
        ];
    }

    /**
     * Calculate per-GAMO rating progress across unlocked COBIT capability levels.
     *
     * @return array{
     *     objective_id: string,
     *     unlocked_rated_count: int,
     *     unlocked_total_activities: int,
     *     total_activities: int,
     *     percent: int,
     *     status: string,
     *     status_label: string,
     *     unlocked_levels: list<int>
     * }
     */
    public function calculateUnlockedProgress($obj, $activityData): array
    {
        $objectiveId = strtoupper(trim((string) ($obj->objective_id ?? '')));
        $grouped = $this->groupActivitiesByLevel($obj);
        $activitiesByLevel = $grouped['activities_by_level'];
        $allLevelsFound = $grouped['levels_found'];

        if ($allLevelsFound === []) {
            return [
                'objective_id' => $objectiveId,
                'unlocked_rated_count' => 0,
                'unlocked_total_activities' => 0,
                'total_activities' => 0,
                'percent' => 0,
                'status' => 'not_started',
                'status_label' => 'Belum Dinilai',
                'unlocked_levels' => [],
            ];
        }

        $totalActivities = array_sum(array_map('count', $activitiesByLevel));
        $minLevel = min($allLevelsFound);
        $unlockedRatedCount = 0;
        $unlockedTotalActivities = 0;
        $unlockedLevels = [];

        for ($level = $minLevel; $level <= 5; $level++) {
            $acts = $activitiesByLevel[$level] ?? [];
            if ($acts === []) {
                // Match frontend lock rule: missing previous level leaves subsequent levels locked.
                break;
            }

            $levelTotal = count($acts);
            $levelRated = 0;
            $levelSum = 0.0;

            foreach ($acts as $act) {
                $rating = $this->ratingService->extractAchievedRatingOrNull($activityData, (string) $act->activity_id);
                if ($rating !== null && in_array($rating, ['N', 'P', 'L', 'F'], true)) {
                    $levelRated++;
                    $levelSum += $this->ratingService->getRatingNumericValue($rating);
                }
            }

            $unlockedTotalActivities += $levelTotal;
            $unlockedRatedCount += $levelRated;
            $unlockedLevels[] = $level;

            $levelScore = $levelSum / $levelTotal;
            if ($this->ratingService->getScoreLetter($levelScore) !== 'F') {
                break;
            }
        }

        $percent = $unlockedTotalActivities > 0
            ? (int) round(min(100, ($unlockedRatedCount / $unlockedTotalActivities) * 100))
            : 0;

        if ($unlockedTotalActivities > 0 && $unlockedRatedCount >= $unlockedTotalActivities) {
            $status = 'complete';
            $statusLabel = 'Selesai';
        } elseif ($unlockedRatedCount > 0) {
            $status = 'in_progress';
            $statusLabel = 'Sebagian';
        } else {
            $status = 'not_started';
            $statusLabel = 'Belum Dinilai';
        }

        return [
            'objective_id' => $objectiveId,
            'unlocked_rated_count' => $unlockedRatedCount,
            'unlocked_total_activities' => $unlockedTotalActivities,
            'total_activities' => $totalActivities,
            'percent' => $percent,
            'status' => $status,
            'status_label' => $statusLabel,
            'unlocked_levels' => $unlockedLevels,
        ];
    }

    /**
     * @return array{
     *     final_level:int,
     *     final_score:float,
     *     progress_level:int,
     *     progress_score:float,
     *     rating_letter:string,
     *     rating_string:string,
     *     display_value:float,
     *     display_value_label:string,
     *     level_scores:array<int, array{score:float, letter:string}>
     * }
     */
    public function calculateObjectiveAssessmentMetrics($obj, $activityData): array
    {
        $grouped = $this->groupActivitiesByLevel($obj);
        $activitiesByLevel = $grouped['activities_by_level'];
        $allLevelsFound = $grouped['levels_found'];

        if (empty($allLevelsFound)) {
            return [
                'final_level' => 0,
                'final_score' => 0.0,
                'progress_level' => 0,
                'progress_score' => 0.0,
                'rating_letter' => 'N',
                'rating_string' => '0N',
                'display_value' => 0.0,
                'display_value_label' => '0.00',
                'level_scores' => [],
            ];
        }

        $minLevel = min($allLevelsFound);

        $getScore = function ($lvl) use ($activitiesByLevel, $activityData) {
            $acts = $activitiesByLevel[$lvl] ?? [];
            if (empty($acts)) {
                return 0.0;
            }
            $vals = 0;
            foreach ($acts as $a) {
                $vals += $this->ratingService->getRatingNumericValue($this->ratingService->extractAchievedRating($activityData, $a->activity_id));
            }

            return $vals / count($acts);
        };

        $levelScores = [];
        foreach (range($minLevel, 5) as $level) {
            $score = $getScore($level);
            $levelScores[$level] = [
                'score' => $score,
                'letter' => $this->ratingService->getScoreLetter($score),
            ];
        }

        $progressLevel = 0;
        $progressScore = 0.0;
        for ($level = 5; $level >= $minLevel; $level--) {
            $score = $levelScores[$level]['score'] ?? 0.0;
            if ($this->ratingService->isAchievedScore($score)) {
                $progressLevel = $level;
                $progressScore = $score;
                break;
            }
        }

        $getCapabilityScore = function (int $level) use ($levelScores, $minLevel): float {
            if ($level < $minLevel) {
                return 1.0;
            }

            return $levelScores[$level]['score'] ?? 0.0;
        };

        $score2 = $getCapabilityScore(2);
        $score3 = $getCapabilityScore(3);
        $score4 = $getCapabilityScore(4);
        $score5 = $getCapabilityScore(5);

        $finalLevel = 0;
        if ($score2 <= AssessmentRatingService::SCORE_THRESHOLD_PARTIAL) {
            $finalLevel = 0;
        } elseif ($score2 <= AssessmentRatingService::SCORE_THRESHOLD_LARGELY) {
            $finalLevel = 1;
        } elseif ($score2 <= AssessmentRatingService::SCORE_THRESHOLD_FULLY) {
            $finalLevel = 2;
        } else {
            if ($score3 <= AssessmentRatingService::SCORE_THRESHOLD_LARGELY) {
                $finalLevel = 2;
            } elseif ($score3 <= AssessmentRatingService::SCORE_THRESHOLD_FULLY) {
                $finalLevel = 3;
            } else {
                if ($score4 <= AssessmentRatingService::SCORE_THRESHOLD_LARGELY) {
                    $finalLevel = 3;
                } elseif ($score4 <= AssessmentRatingService::SCORE_THRESHOLD_FULLY) {
                    $finalLevel = 4;
                } else {
                    $finalLevel = $score5 <= AssessmentRatingService::SCORE_THRESHOLD_LARGELY ? 4 : 5;
                }
            }
        }

        if ($minLevel > 2 && ($levelScores[$minLevel]['score'] ?? 0.0) <= AssessmentRatingService::SCORE_THRESHOLD_PARTIAL) {
            $finalLevel = 0;
        }

        $ratingSourceLevel = $finalLevel > 0 ? max(2, $finalLevel) : null;
        if ($ratingSourceLevel !== null && ! isset($levelScores[$ratingSourceLevel])) {
            $ratingSourceLevel = $minLevel;
        }

        $finalScore = $ratingSourceLevel !== null ? ($levelScores[$ratingSourceLevel]['score'] ?? 0.0) : 0.0;
        $ratingLetter = $progressLevel > 0 ? $this->ratingService->getScoreLetter($progressScore) : 'N';
        $displayValue = $progressLevel > 0 ? round(($progressLevel - 1) + $progressScore, 2) : 0.0;

        return [
            'final_level' => $finalLevel,
            'final_score' => $finalScore,
            'progress_level' => $progressLevel,
            'progress_score' => $progressScore,
            'rating_letter' => $ratingLetter,
            'rating_string' => $progressLevel > 0 ? $progressLevel.$ratingLetter : '0N',
            'display_value' => $displayValue,
            'display_value_label' => number_format($displayValue, 2, '.', ''),
            'level_scores' => $levelScores,
        ];
    }
}
