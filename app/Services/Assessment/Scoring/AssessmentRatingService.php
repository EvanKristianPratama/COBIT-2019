<?php

namespace App\Services\Assessment\Scoring;

class AssessmentRatingService
{
    public const SCORE_THRESHOLD_PARTIAL = 0.15;

    public const SCORE_THRESHOLD_LARGELY = 0.50;

    public const SCORE_THRESHOLD_FULLY = 0.85;

    /**
     * Convert score to letter grade
     */
    public function scoreToLetter($score)
    {
        if ($score > 0.85) {
            return 'F';
        }
        if ($score > 0.50) {
            return 'L';
        }
        if ($score > 0.15) {
            return 'P';
        }

        return 'N';
    }

    /**
     * Convert letter grade to score (for loading data)
     */
    public function letterToScore($letter)
    {
        $scoreMap = [
            'N' => 0.00,
            'P' => 1 / 3,
            'L' => 2 / 3,
            'F' => 1.00,
        ];

        return $scoreMap[$letter] ?? 0.00;
    }

    public function getScoreLetter(float $score): string
    {
        if ($score > self::SCORE_THRESHOLD_FULLY) {
            return 'F';
        }
        if ($score > self::SCORE_THRESHOLD_LARGELY) {
            return 'L';
        }
        if ($score > self::SCORE_THRESHOLD_PARTIAL) {
            return 'P';
        }

        return 'N';
    }

    public function isAchievedScore(float $score): bool
    {
        return $score > self::SCORE_THRESHOLD_PARTIAL;
    }

    public function getRatingNumericValue(?string $rating): float
    {
        return match ($rating) {
            'F' => 1.0,
            'L' => 2.0 / 3.0,
            'P' => 1.0 / 3.0,
            default => 0.0,
        };
    }

    public function extractAchievedRating($activityData, string $activityId): string
    {
        return $this->extractAchievedRatingOrNull($activityData, $activityId) ?? 'N';
    }

    /**
     * Extract explicit activity rating ('N'|'P'|'L'|'F'), or null when unrated.
     */
    public function extractAchievedRatingOrNull($activityData, int|string $activityId): ?string
    {
        $raw = null;

        if ($activityData instanceof \Illuminate\Support\Collection) {
            $activity = $activityData->get($activityId) ?? $activityData->get((int) $activityId) ?? $activityData->get((string) $activityId);
            $raw = is_array($activity) ? ($activity['level_achieved'] ?? null) : ($activity?->level_achieved ?? null);
        } elseif (is_array($activityData)) {
            $key = array_key_exists($activityId, $activityData)
                ? $activityId
                : (array_key_exists((int) $activityId, $activityData) ? (int) $activityId : (string) $activityId);
            if (array_key_exists($key, $activityData)) {
                $activity = $activityData[$key];
                if (is_array($activity)) {
                    $raw = $activity['level_achieved'] ?? null;
                } elseif (is_object($activity)) {
                    $raw = $activity->level_achieved ?? null;
                }
            }
        } elseif ($activityData instanceof \ArrayAccess && isset($activityData[$activityId])) {
            $raw = $activityData[$activityId]['level_achieved'] ?? null;
        }

        if ($raw === null) {
            return null;
        }

        $normalized = strtoupper(trim((string) $raw));

        return $normalized !== '' ? $normalized : null;
    }
}
