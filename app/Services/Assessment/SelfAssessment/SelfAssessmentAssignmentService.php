<?php

namespace App\Services\Assessment\SelfAssessment;

use App\Models\MstEval;
use App\Models\MstObjective;
use App\Models\MstOrganization;
use App\Models\SelfAssessmentAssignment;
use App\Models\SelfAssessmentGamo;
use App\Models\TrsEvalDetail;
use App\Models\TrsScoping;
use App\Models\User;
use App\Services\Assessment\Access\AssessmentAccessService;
use App\Services\Assessment\Confirmation\AssessmentConfirmationService;
use App\Services\Auth\UserOrganizationService;
use App\Services\CobitRole\CobitRoleAccessService;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SelfAssessmentAssignmentService
{
    public function __construct(
        private readonly AssessmentAccessService $assessmentAccessService,
        private readonly UserOrganizationService $userOrganizationService,
        private readonly CobitRoleAccessService $cobitRoleAccess,
        private readonly ?AssessmentConfirmationService $confirmationService = null
    ) {
    }

    public function canManageAssignments(User $actor): bool
    {
        return $actor->isAdmin() || $actor->can(PermissionCatalog::AssessmentsInput);
    }

    /**
     * @return Collection<int, MstOrganization>
     */
    public function manageableOrganizations(User $actor): Collection
    {
        if ($actor->isAdmin()) {
            return MstOrganization::query()
                ->where('is_active', true)
                ->orderBy('organization_name')
                ->get(['organization_id', 'organization_name']);
        }

        return $actor->assignedOrganizations();
    }

    public function canManageOrganization(User $actor, int $organizationId): bool
    {
        if ($actor->isAdmin()) {
            return MstOrganization::query()
                ->where('organization_id', $organizationId)
                ->where('is_active', true)
                ->exists();
        }

        return $actor->hasOrganizationId($organizationId);
    }

    /**
     * Active, approved non-admin accounts that may receive a self-assessment assignment.
     *
     * @return Collection<int, User>
     */
    public function assignableUsers(): Collection
    {
        return User::query()
            ->where('role', \App\Enums\UserRole::User->value)
            ->whereNotNull('access_profile')
            ->where('isActivated', true)
            ->with(['organizations:organization_id,organization_name'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'jabatan', 'role', 'access_profile', 'organization_id', 'organisasi', 'isActivated'])
            // Pending accounts are approved by Admin in Manage User first (BR-06).
            ->reject(fn (User $user): bool => $user->requiresAdminApproval())
            ->values();
    }

    /**
     * Candidate auditees for one organization. Company membership is managed by Admin,
     * so an Assessor only sees accounts Admin already placed in the organization.
     * Admin also sees other eligible accounts; saving links them to the organization.
     *
     * @return Collection<int, User>
     */
    public function assignableUsersForOrganization(User $actor, int $organizationId): Collection
    {
        $users = $this->assignableUsers();

        if ($actor->isAdmin()) {
            return $users;
        }

        return $users
            ->filter(fn (User $user): bool => $user->hasOrganizationId($organizationId))
            ->values();
    }

    /**
     * @return Collection<int, MstEval>
     */
    public function manageableEvaluationsForOrganization(User $actor, int $organizationId): Collection
    {
        if (! $this->canManageOrganization($actor, $organizationId)) {
            return collect();
        }

        $query = $actor->isAdmin()
            ? MstEval::query()
            : $this->assessmentAccessService->queryAccessible($actor);

        return $query
            ->where('mst_eval.organization_id', $organizationId)
            ->with(['organization:organization_id,organization_name'])
            ->orderByDesc('tahun')
            ->orderByDesc('eval_id')
            ->get()
            ->filter(fn (MstEval $evaluation): bool => $actor->isAdmin() || $this->assessmentAccessService->canManage($actor, $evaluation))
            ->values();
    }

    /**
     * @return array{objectives: Collection<int, MstObjective>, has_defined_scope: bool}
     */
    public function evaluationGamos(MstEval $evaluation): array
    {
        $focusAreaId = (int) ($evaluation->focus_area_id ?: 1);
        $scopeIds = TrsScoping::query()
            ->where('eval_id', $evaluation->eval_id)
            ->pluck('id');

        $selectedDomains = $scopeIds->isEmpty()
            ? []
            : TrsEvalDetail::query()
                ->whereIn('scoping_id', $scopeIds)
                ->pluck('domain_id')
                ->map(fn ($domain): string => strtoupper(trim((string) $domain)))
                ->filter()
                ->unique()
                ->values()
                ->all();

        $query = MstObjective::query()
            ->where('focus_area_id', $focusAreaId)
            ->orderBy('objective_id');

        if ($selectedDomains !== []) {
            $query->where(function ($builder) use ($selectedDomains): void {
                foreach ($selectedDomains as $domain) {
                    if (in_array($domain, ['EDM', 'APO', 'BAI', 'DSS', 'MEA'], true)) {
                        $builder->orWhere('objective_id', 'like', $domain.'%');
                    } else {
                        $builder->orWhere('objective_id', $domain);
                    }
                }
            });
        }

        return [
            'objectives' => $query->get(['objective_id', 'objective']),
            'has_defined_scope' => $selectedDomains !== [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function contextForOrganization(User $actor, int $organizationId, ?int $evalId = null, ?int $targetUserId = null): array
    {
        if (! $this->canManageOrganization($actor, $organizationId)) {
            throw new AuthorizationException('Anda tidak memiliki akses untuk mengelola organisasi ini.');
        }

        $evaluations = $this->manageableEvaluationsForOrganization($actor, $organizationId);
        $selectedEval = $evalId
            ? $evaluations->firstWhere('eval_id', $evalId)
            : $evaluations->first();

        if ($evalId !== null && ! $selectedEval) {
            throw new AuthorizationException('Assessment tidak ditemukan pada organisasi atau akses Anda.');
        }

        $gamoPayload = $selectedEval
            ? $this->evaluationGamos($selectedEval)
            : ['objectives' => collect(), 'has_defined_scope' => false];

        $userRaci = [];
        $userInOrganization = null;
        if ($targetUserId !== null) {
            $targetUser = User::with(['organizations'])->find($targetUserId);
            if ($targetUser) {
                $userInOrganization = $targetUser->hasOrganizationId($organizationId);
                if (
                    Schema::hasTable('mst_roles')
                    && Schema::hasTable('trs_usercobitrole')
                    && Schema::hasTable('trs_practroles')
                ) {
                    $userRaci = $this->cobitRoleAccess->objectiveRaciFor($targetUser);
                }
            }
        }

        $existingAssignments = $selectedEval
            ? $this->assignmentsForEvaluation($selectedEval)
            : collect();

        $candidateUsers = $this->assignableUsersForOrganization($actor, $organizationId);
        $evaluationGamoIds = $gamoPayload['objectives']
            ->pluck('objective_id')
            ->map(fn ($id): string => strtoupper(trim((string) $id)))
            ->all();
        $candidateRaci = $this->raciSuggestions($candidateUsers, $evaluationGamoIds);
        $hasCobitRoles = $this->hasCobitRoleTables();
        if ($hasCobitRoles) {
            $candidateUsers->loadMissing('cobitRoles');
        }

        return [
            'organization_id' => $organizationId,
            'organization_name' => MstOrganization::query()->whereKey($organizationId)->value('organization_name') ?? '-',
            'sync_url' => route('assessment.assignments.sync-gamo'),
            'scopes' => $selectedEval ? $this->evaluationScopes($selectedEval) : [],
            'users' => $candidateUsers->map(fn (User $candidate): array => [
                'id' => (int) $candidate->id,
                'name' => $candidate->name,
                'email' => $candidate->email,
                'access_profile_label' => $candidate->displayAccessProfileLabel(),
                'cobit_roles' => $hasCobitRoles
                    ? $candidate->cobitRoles->pluck('role')->map(fn ($role): string => trim((string) $role))->filter()->values()->all()
                    : [],
                'in_organization' => $candidate->hasOrganizationId($organizationId),
                'organization_ids' => $candidate->organizationIds(),
                'organization_summary' => $candidate->displayOrganizationSummary(),
                'raci' => $candidateRaci[$candidate->id] ?? (object) [],
            ])->values()->all(),
            'evaluations' => $evaluations->map(fn (MstEval $evaluation): array => [
                'eval_id' => (int) $evaluation->eval_id,
                'encrypted_id' => $evaluation->encrypted_id,
                'tahun' => (string) ($evaluation->tahun ?? '-'),
                'status' => (string) ($evaluation->status ?? 'draft'),
                'organization_name' => $evaluation->organization?->organization_name ?? '-',
            ])->values()->all(),
            'selected_eval_id' => $selectedEval?->eval_id,
            'has_defined_scope' => $gamoPayload['has_defined_scope'],
            'gamos' => $gamoPayload['objectives']->map(fn (MstObjective $objective): array => [
                'objective_id' => $objective->objective_id,
                'objective_name' => trim((string) $objective->objective, '" '),
                'raci' => $userRaci[$objective->objective_id] ?? null,
            ])->values()->all(),
            'user_in_organization' => $userInOrganization,
            'assignments' => $existingAssignments->map(fn (SelfAssessmentAssignment $assignment): array => [
                'id' => (int) $assignment->id,
                'user_id' => (int) $assignment->user_id,
                'user_name' => $assignment->user?->name ?? '-',
                'user_email' => $assignment->user?->email ?? '-',
                'access_profile_label' => $assignment->user?->displayAccessProfileLabel() ?? '-',
                'status' => $assignment->status,
                'status_label' => $assignment->statusLabel(),
                'status_badge_class' => $assignment->statusBadgeClass(),
                'assessor_note' => $assignment->assessor_note,
                'objective_ids' => $assignment->objectiveIds(),
                'entries_count' => $assignment->entries->count(),
                'review_url' => route('assessment.self-assessment.review', [
                    'evalId' => $selectedEval->encrypted_id,
                    'assignment_id' => $assignment->id,
                ]),
                'update_url' => route('assessment.assignments.update', $assignment->id),
                'destroy_url' => route('assessment.assignments.destroy', $assignment->id),
            ])->values()->all(),
        ];
    }

    /**
     * @return Collection<int, SelfAssessmentAssignment>
     */
    public function assignmentsForEvaluation(MstEval $evaluation): Collection
    {
        return SelfAssessmentAssignment::query()
            ->where('eval_id', $evaluation->eval_id)
            ->with([
                'user:id,name,email,role,access_profile,organization_id,organisasi',
                'gamos',
                'entries:id,assignment_id,activity_id',
            ])
            ->orderByDesc('updated_at')
            ->get();
    }

    /**
     * Scopes of one evaluation with how many GAMO each one covers.
     *
     * @return list<array{name: string, gamo_count: int}>
     */
    public function evaluationScopes(MstEval $evaluation): array
    {
        return TrsScoping::query()
            ->where('eval_id', $evaluation->eval_id)
            ->select(['id', 'nama_scope'])
            ->withCount('details')
            ->orderBy('id')
            ->get()
            ->map(fn (TrsScoping $scope): array => [
                'name' => trim((string) $scope->nama_scope) ?: 'Default',
                'gamo_count' => (int) $scope->details_count,
            ])
            ->all();
    }

    /**
     * RACI of each candidate on the evaluation's GAMO. Shown as a suggestion only; it never limits assignment.
     *
     * @param  Collection<int, User>  $users
     * @param  list<string>  $objectiveIds
     * @return array<int, array<string, string>>
     */
    private function raciSuggestions(Collection $users, array $objectiveIds): array
    {
        if ($users->isEmpty() || $objectiveIds === [] || ! $this->hasCobitRoleTables()) {
            return [];
        }

        $users->loadMissing('cobitRoles');
        $wanted = array_flip($objectiveIds);
        $raciByRoleSet = [];
        $suggestions = [];

        foreach ($users as $user) {
            $roleIds = $this->cobitRoleAccess->roleIdsFor($user);
            if ($roleIds === []) {
                continue;
            }

            sort($roleIds);
            $roleKey = implode(',', $roleIds);
            $raciByRoleSet[$roleKey] ??= $this->cobitRoleAccess->objectiveRaciFor($user);

            $raci = array_intersect_key($raciByRoleSet[$roleKey], $wanted);
            if ($raci !== []) {
                $suggestions[(int) $user->id] = $raci;
            }
        }

        return $suggestions;
    }

    private function hasCobitRoleTables(): bool
    {
        return Schema::hasTable('mst_roles')
            && Schema::hasTable('trs_usercobitrole')
            && Schema::hasTable('trs_practroles');
    }

    /**
     * GAMO-centric assignment: the given users become exactly the auditees ("pengisi") of one GAMO.
     * Added users get the GAMO appended to their assignment. Removed users lose only this GAMO;
     * an assignment left without any GAMO is revoked.
     *
     * @param  array{organization_id: int|string, eval_id: int|string, objective_id: string, user_ids?: array<int, int|string>|null, assessor_note?: string|null}  $payload
     * @return array{added: int, removed: int}
     */
    public function syncGamoAssignees(User $actor, array $payload): array
    {
        $organizationId = (int) $payload['organization_id'];
        $evaluation = $this->resolveManagedEvaluation($actor, $organizationId, (int) $payload['eval_id']);

        $objectiveId = strtoupper(trim((string) $payload['objective_id']));
        if (! in_array($objectiveId, $this->allowedObjectiveIds($evaluation), true)) {
            throw ValidationException::withMessages([
                'objective_id' => 'GAMO tidak termasuk dalam scope assessment.',
            ]);
        }

        $userIds = collect($payload['user_ids'] ?? [])
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $targetUsers = User::with('organizations')->whereIn('id', $userIds)->get();
        if ($targetUsers->count() !== count($userIds)) {
            throw ValidationException::withMessages(['user_ids' => 'Sebagian user tidak ditemukan.']);
        }

        foreach ($targetUsers as $targetUser) {
            $this->assertAssignableUser($actor, $targetUser, $organizationId, 'user_ids');
        }

        $note = trim((string) ($payload['assessor_note'] ?? ''));
        $note = $note !== '' ? $note : null;

        return DB::transaction(function () use ($actor, $evaluation, $organizationId, $objectiveId, $userIds, $targetUsers, $note): array {
            $existing = SelfAssessmentAssignment::query()
                ->where('eval_id', $evaluation->eval_id)
                ->get()
                ->keyBy('user_id');
            $added = 0;
            $removed = 0;

            foreach ($targetUsers as $targetUser) {
                $this->linkUserToEvaluation($actor, $targetUser, $organizationId, $evaluation);

                $assignment = $existing->get($targetUser->id) ?? SelfAssessmentAssignment::create([
                    'eval_id' => $evaluation->eval_id,
                    'user_id' => $targetUser->id,
                    'assigned_by' => $actor->id,
                ]);

                if ($note !== null) {
                    $assignment->assessor_note = $note;
                    $assignment->save();
                }

                if ($assignment->gamos()->firstOrCreate(['objective_id' => $objectiveId])->wasRecentlyCreated) {
                    $added++;
                }
            }

            foreach ($existing as $userId => $assignment) {
                if (in_array((int) $userId, $userIds, true)) {
                    continue;
                }

                if (SelfAssessmentGamo::query()->where('assignment_id', $assignment->id)->where('objective_id', $objectiveId)->delete() === 0) {
                    continue;
                }

                $removed++;
                if (! SelfAssessmentGamo::query()->where('assignment_id', $assignment->id)->exists()) {
                    $assignment->delete();
                }
            }

            if ($evaluation->status === 'finished') {
                ($this->confirmationService ?? app(AssessmentConfirmationService::class))
                    ->openSessionOnFinish($evaluation);
            }

            return ['added' => $added, 'removed' => $removed];
        });
    }

    /**
     * @param  array{organization_id: int|string, eval_id: int|string, user_id: int|string, objective_ids: array<int, string>, assessor_note?: string|null}  $payload
     */
    public function upsertAssignment(User $actor, array $payload): SelfAssessmentAssignment
    {
        $organizationId = (int) $payload['organization_id'];
        $evaluation = $this->resolveManagedEvaluation($actor, $organizationId, (int) $payload['eval_id']);
        $objectiveIds = collect($payload['objective_ids'] ?? [])
            ->map(fn ($id): string => strtoupper(trim((string) $id)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $targetUser = User::with('organizations')->findOrFail((int) $payload['user_id']);
        $this->assertAssignableUser($actor, $targetUser, $organizationId, 'user_id');

        if ($objectiveIds === [] || array_diff($objectiveIds, $this->allowedObjectiveIds($evaluation)) !== []) {
            throw ValidationException::withMessages([
                'objective_ids' => 'Pilih minimal satu GAMO yang valid sesuai scope assessment.',
            ]);
        }

        return DB::transaction(function () use ($actor, $targetUser, $organizationId, $evaluation, $objectiveIds, $payload): SelfAssessmentAssignment {
            $this->linkUserToEvaluation($actor, $targetUser, $organizationId, $evaluation);

            $assignment = SelfAssessmentAssignment::updateOrCreate(
                [
                    'eval_id' => $evaluation->eval_id,
                    'user_id' => $targetUser->id,
                ],
                [
                    'assigned_by' => $actor->id,
                    'assessor_note' => isset($payload['assessor_note']) && trim((string) $payload['assessor_note']) !== ''
                        ? trim((string) $payload['assessor_note'])
                        : null,
                ]
            );

            $assignment->gamos()
                ->whereNotIn('objective_id', $objectiveIds)
                ->delete();

            foreach ($objectiveIds as $objectiveId) {
                $assignment->gamos()->firstOrCreate([
                    'objective_id' => $objectiveId,
                ]);
            }

            if ($evaluation->status === 'finished') {
                ($this->confirmationService ?? app(AssessmentConfirmationService::class))
                    ->openSessionOnFinish($evaluation);
            }

            return $assignment->fresh(['user', 'evaluation', 'gamos']);
        });
    }

    public function updateAssignmentGamos(User $actor, SelfAssessmentAssignment $assignment, array $payload): SelfAssessmentAssignment
    {
        $evaluation = $assignment->evaluation()->firstOrFail();

        return $this->upsertAssignment($actor, [
            'organization_id' => (int) ($evaluation->organization_id ?? $payload['organization_id'] ?? 0),
            'eval_id' => (int) $assignment->eval_id,
            'user_id' => (int) $assignment->user_id,
            'objective_ids' => $payload['objective_ids'] ?? [],
            'assessor_note' => $payload['assessor_note'] ?? $assignment->assessor_note,
        ]);
    }

    private function resolveManagedEvaluation(User $actor, int $organizationId, int $evalId): MstEval
    {
        if (! $this->canManageAssignments($actor)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengatur penugasan assessment.');
        }

        if (! $this->canManageOrganization($actor, $organizationId)) {
            throw new AuthorizationException('Anda tidak memiliki akses pada organisasi yang dipilih.');
        }

        $evaluation = MstEval::query()->findOrFail($evalId);
        if (! $actor->isAdmin() && ! $this->assessmentAccessService->canManage($actor, $evaluation)) {
            throw new AuthorizationException('Anda tidak memiliki izin mengelola assessment ini.');
        }

        if ($evaluation->organization_id !== null && (int) $evaluation->organization_id !== $organizationId) {
            throw ValidationException::withMessages([
                'eval_id' => 'Assessment tidak termasuk dalam organisasi yang dipilih.',
            ]);
        }

        return $evaluation;
    }

    private function assertAssignableUser(User $actor, User $targetUser, int $organizationId, string $field): void
    {
        if ($targetUser->isAdmin() || ! $targetUser->isActivated || $targetUser->rawAccessProfile() === null) {
            throw ValidationException::withMessages([
                $field => "User {$targetUser->name} harus berstatus aktif dan sudah disetujui paket aksesnya oleh Admin.",
            ]);
        }

        if (! $actor->isAdmin() && ! $targetUser->hasOrganizationId($organizationId)) {
            throw ValidationException::withMessages([
                $field => "User {$targetUser->name} belum terdaftar di organisasi ini. Minta Admin menambahkan user ke organisasi terlebih dahulu.",
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function allowedObjectiveIds(MstEval $evaluation): array
    {
        return $this->evaluationGamos($evaluation)['objectives']
            ->pluck('objective_id')
            ->map(fn ($id): string => strtoupper(trim((string) $id)))
            ->all();
    }

    /**
     * Admin may place the user in the organization; everyone gets evaluation access for the workspace.
     */
    private function linkUserToEvaluation(User $actor, User $targetUser, int $organizationId, MstEval $evaluation): void
    {
        if ($actor->isAdmin()) {
            $this->userOrganizationService->attachOrganization($targetUser, $organizationId, $actor);
        }

        if ($evaluation->organization_id === null) {
            $evaluation->organization_id = $organizationId;
            $evaluation->save();
        }

        $this->assessmentAccessService->assign($targetUser, $evaluation, $actor);
    }

    public function revokeAssignment(User $actor, SelfAssessmentAssignment $assignment): void
    {
        if (! $this->canManageAssignments($actor)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mencabut penugasan.');
        }

        $evaluation = $assignment->evaluation()->first();
        if ($evaluation && ! $actor->isAdmin() && ! $this->assessmentAccessService->canManage($actor, $evaluation)) {
            throw new AuthorizationException('Anda tidak memiliki izin mengelola assessment ini.');
        }

        $assignment->delete();

        if ($evaluation && $evaluation->status === 'finished') {
            ($this->confirmationService ?? app(AssessmentConfirmationService::class))
                ->openSessionOnFinish($evaluation);
        }
    }
}
