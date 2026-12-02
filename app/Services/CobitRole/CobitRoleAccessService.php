<?php

namespace App\Services\CobitRole;

use App\Enums\CobitStakeholderGroup;
use App\Models\MstRoles;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Per-user view of the COBIT role model: which roles a user holds, which activities
 * a read-only Auditee may see (RACI), and which Design Factors the user may open.
 */
class CobitRoleAccessService
{
    /** Legacy free-text `jabatan` values that are not COBIT stakeholder groups. */
    private const LEGACY_JABATAN_DESIGN_FACTORS = [
        'Staff' => [4],
        'Guest' => CobitStakeholderGroup::ALL_DESIGN_FACTORS,
        'Administrator' => CobitStakeholderGroup::ALL_DESIGN_FACTORS,
    ];

    public function __construct(
        private readonly CobitRoleRaciService $raci
    ) {
    }

    /**
     * @return Collection<int, MstRoles>
     */
    public function rolesFor(User $user): Collection
    {
        if (! $user->relationLoaded('cobitRoles')) {
            $user->setRelation('cobitRoles', $user->cobitRoles()->get());
        }

        return $user->cobitRoles;
    }

    /**
     * @return list<int>
     */
    public function roleIdsFor(User $user): array
    {
        return $this->rolesFor($user)->pluck('role_id')->map(fn ($roleId): int => (int) $roleId)->values()->all();
    }

    /**
     * Data for the compact "Role COBIT anda" card.
     *
     * @return array{roles: Collection<int, MstRoles>, design_factors: string, gamo_count: int}
     */
    public function summaryFor(User $user): array
    {
        return [
            'roles' => $this->rolesFor($user),
            'design_factors' => CobitStakeholderGroup::formatDesignFactors($this->allowedDesignFactors($user)),
            'gamo_count' => count($this->objectiveRaciFor($user)),
        ];
    }

    /**
     * Only read-only (Auditee) accounts are limited by RACI; assessors and admins see everything.
     */
    public function isRaciScoped(User $user): bool
    {
        return ! $user->isAdmin() && (bool) $user->accessProfileEnum()?->isReadOnly();
    }

    /**
     * @return list<int>|null null = no restriction
     */
    public function visibleActivityIds(User $user): ?array
    {
        return $this->isRaciScoped($user)
            ? $this->raci->visibleActivityIds($this->roleIdsFor($user))
            : null;
    }

    public function activityVisibilityFor(User $user): ActivityVisibility
    {
        $activityIds = $this->visibleActivityIds($user);

        return $activityIds === null ? ActivityVisibility::all() : ActivityVisibility::only($activityIds);
    }

    /**
     * @return array<string, string> objective id => RACI letter of the user's roles
     */
    public function objectiveRaciFor(User $user): array
    {
        return $this->raci->objectiveRaci($this->roleIdsFor($user));
    }

    /**
     * Roles listed on the role matrix page: Auditee sees own roles only.
     *
     * @return Collection<int, MstRoles>
     */
    public function visibleRoles(User $user): Collection
    {
        return $this->raci->roles($this->isRaciScoped($user) ? $this->roleIdsFor($user) : null);
    }

    /**
     * @return list<int>
     */
    public function allowedDesignFactors(User $user): array
    {
        if ($user->isAdmin()) {
            return CobitStakeholderGroup::ALL_DESIGN_FACTORS;
        }

        $roles = $this->rolesFor($user);

        if ($roles->isNotEmpty()) {
            return $roles
                ->map(fn (MstRoles $role): ?CobitStakeholderGroup => $role->stakeholderGroup())
                ->filter()
                ->flatMap(fn (CobitStakeholderGroup $group): array => $group->designFactors())
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        $jabatan = (string) $user->jabatan;

        return CobitStakeholderGroup::tryFrom($jabatan)?->designFactors()
            ?? self::LEGACY_JABATAN_DESIGN_FACTORS[$jabatan]
            ?? [];
    }

    /**
     * @param  list<int|string>  $roleIds
     */
    public function syncRoles(User $user, array $roleIds, ?User $assignedBy = null): void
    {
        $ids = collect($roleIds)
            ->map(fn ($roleId): int => (int) $roleId)
            ->filter(fn (int $roleId): bool => $roleId > 0)
            ->unique()
            ->values()
            ->all();

        $user->cobitRoles()->syncWithPivotValues($ids, ['assigned_by' => $assignedBy?->id]);
        $user->unsetRelation('cobitRoles');
    }
}
