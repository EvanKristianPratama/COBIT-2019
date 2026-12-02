<?php

use App\Enums\UserAccessProfile;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\UserAuthorizationService;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guardName = 'web';
        $now = now();

        foreach ([PermissionCatalog::AssessmentsResultView, PermissionCatalog::SpreadsheetUse] as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission, 'guard_name' => $guardName],
                ['updated_at' => $now, 'created_at' => $now]
            );
        }

        $adminRoleId = DB::table('roles')->where('name', UserRole::Admin->value)->value('id');
        if ($adminRoleId && Schema::hasTable('role_has_permissions')) {
            foreach ([PermissionCatalog::AssessmentsResultView, PermissionCatalog::SpreadsheetUse] as $permission) {
                $permissionId = DB::table('permissions')->where('name', $permission)->value('id');
                if ($permissionId) {
                    DB::table('role_has_permissions')->updateOrInsert(
                        ['permission_id' => $permissionId, 'role_id' => $adminRoleId],
                        []
                    );
                }
            }
        }

        if (Schema::hasTable('mst_access_profiles') && Schema::hasTable('trs_access_profile_permissions')) {
            $profiles = DB::table('mst_access_profiles')->pluck('access_profile_id', 'access_profile_key');

            foreach ([UserAccessProfile::DesignFactorEditor, UserAccessProfile::Assessor] as $profile) {
                $profileId = $profiles[$profile->value] ?? null;
                if (! $profileId) {
                    continue;
                }

                foreach ($profile->defaultPermissions() as $permission) {
                    DB::table('trs_access_profile_permissions')->updateOrInsert(
                        ['access_profile_id' => $profileId, 'permission_name' => $permission],
                        ['updated_at' => $now, 'created_at' => $now]
                    );
                }
            }

            if ($viewerProfileId = ($profiles[UserAccessProfile::Viewer->value] ?? null)) {
                DB::table('trs_access_profile_permissions')
                    ->where('access_profile_id', $viewerProfileId)
                    ->whereIn('permission_name', [
                        PermissionCatalog::DesignFactorsView,
                        PermissionCatalog::DesignFactorsInput,
                        PermissionCatalog::AssessmentsView,
                        PermissionCatalog::AssessmentsInput,
                        PermissionCatalog::SpreadsheetUse,
                    ])
                    ->delete();

                foreach (UserAccessProfile::Viewer->defaultPermissions() as $permission) {
                    DB::table('trs_access_profile_permissions')->updateOrInsert(
                        ['access_profile_id' => $viewerProfileId, 'permission_name' => $permission],
                        ['updated_at' => $now, 'created_at' => $now]
                    );
                }
            }
        }

        if (Schema::hasTable('users') && Schema::hasTable('model_has_permissions')) {
            $authorizationService = app(UserAuthorizationService::class);
            User::query()
                ->where('role', UserRole::User->value)
                ->whereNotNull('access_profile')
                ->get()
                ->each(fn (User $user) => $authorizationService->sync($user));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (Schema::hasTable('trs_access_profile_permissions')) {
            DB::table('trs_access_profile_permissions')
                ->whereIn('permission_name', [PermissionCatalog::AssessmentsResultView, PermissionCatalog::SpreadsheetUse])
                ->delete();
        }

        DB::table('permissions')
            ->whereIn('name', [PermissionCatalog::AssessmentsResultView, PermissionCatalog::SpreadsheetUse])
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
