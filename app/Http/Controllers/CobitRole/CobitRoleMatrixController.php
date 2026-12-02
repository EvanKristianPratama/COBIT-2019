<?php

namespace App\Http\Controllers\CobitRole;

use App\Enums\CobitStakeholderGroup;
use App\Http\Controllers\Controller;
use App\Services\CobitRole\CobitRoleAccessService;
use App\Services\CobitRole\CobitRoleRaciService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CobitRoleMatrixController extends Controller
{
    public function __construct(
        private readonly CobitRoleAccessService $cobitRoleAccess,
        private readonly CobitRoleRaciService $cobitRoleRaci
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $roles = $this->cobitRoleAccess->visibleRoles($user);
        $ownRoleIds = $this->cobitRoleAccess->roleIdsFor($user);

        $selectedRole = $roles->firstWhere('role_id', (int) $request->query('role_id'))
            ?? $roles->first(fn ($role): bool => in_array((int) $role->role_id, $ownRoleIds, true))
            ?? $roles->first();

        return view('cobit_role.index', [
            'roles' => $roles,
            'ownRoleIds' => $ownRoleIds,
            'selectedRole' => $selectedRole,
            'selectedDesignFactors' => CobitStakeholderGroup::formatDesignFactors(
                $selectedRole?->stakeholderGroup()?->designFactors() ?? []
            ),
            'gamos' => $selectedRole ? $this->cobitRoleRaci->matrixFor($selectedRole) : [],
            'isRaciScoped' => $this->cobitRoleAccess->isRaciScoped($user),
        ]);
    }
}
