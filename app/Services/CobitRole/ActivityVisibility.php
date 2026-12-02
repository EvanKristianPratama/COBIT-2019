<?php

namespace App\Services\CobitRole;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Which COBIT activities a viewer may see in assessment detail (RACI-driven for Auditee).
 * Unrestricted for assessors/admins; restricted to an id list for read-only accounts.
 */
final class ActivityVisibility
{
    /** @var array<int, true>|null */
    private readonly ?array $allowed;

    /**
     * @param  list<int>|null  $activityIds  null = unrestricted
     */
    private function __construct(?array $activityIds)
    {
        $this->allowed = $activityIds === null
            ? null
            : array_fill_keys(array_map('intval', $activityIds), true);
    }

    public static function all(): self
    {
        return new self(null);
    }

    /**
     * @param  list<int>  $activityIds
     */
    public static function only(array $activityIds): self
    {
        return new self($activityIds);
    }

    public function isRestricted(): bool
    {
        return $this->allowed !== null;
    }

    public function allows(int|string|null $activityId): bool
    {
        return $this->allowed === null || isset($this->allowed[(int) $activityId]);
    }

    /**
     * Keep only visible activities (models or arrays carrying `activity_id`).
     */
    public function filter(Collection $activities): Collection
    {
        if ($this->allowed === null) {
            return $activities;
        }

        return $activities
            ->filter(fn ($activity): bool => $this->allows(data_get($activity, 'activity_id')))
            ->values();
    }

    /**
     * Drop invisible activities from a loaded objective, and practices left without activities.
     */
    public function pruneObjective(Model $objective): void
    {
        if ($this->allowed === null) {
            return;
        }

        foreach ($objective->practices as $practice) {
            $practice->setRelation('activities', $this->filter($practice->activities));
        }

        $objective->setRelation(
            'practices',
            $objective->practices->filter(fn (Model $practice): bool => $practice->activities->isNotEmpty())->values()
        );
    }
}
