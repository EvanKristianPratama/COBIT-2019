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

        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['name' => PermissionCatalog::AssessmentsSelfAssess, 'guard_name' => 'web'],
            ['updated_at' => $now, 'created_at' => $now]
        );

        $permissionId = DB::table('permissions')
            ->where('name', PermissionCatalog::AssessmentsSelfAssess)
            ->where('guard_name', 'web')
            ->value('id');
        $adminRoleId = DB::table('roles')->where('name', UserRole::Admin->value)->where('guard_name', 'web')->value('id');
        if ($permissionId && $adminRoleId) {
            DB::table('role_has_permissions')->updateOrInsert(
                ['permission_id' => $permissionId, 'role_id' => $adminRoleId],
                []
            );
        }

        if (Schema::hasTable('mst_access_profiles') && Schema::hasTable('trs_access_profile_permissions')) {
            $viewerProfileId = DB::table('mst_access_profiles')
                ->where('access_profile_key', UserAccessProfile::Viewer->value)
                ->value('access_profile_id');

            if ($viewerProfileId) {
                DB::table('trs_access_profile_permissions')->updateOrInsert(
                    [
                        'access_profile_id' => $viewerProfileId,
                        'permission_name' => PermissionCatalog::AssessmentsSelfAssess,
                    ],
                    ['updated_at' => $now, 'created_at' => $now]
                );
            }
        }

        if (Schema::hasTable('users') && Schema::hasTable('model_has_permissions')) {
            $authorizationService = app(UserAuthorizationService::class);
            User::query()
                ->where('role', UserRole::User->value)
                ->where('access_profile', UserAccessProfile::Viewer->value)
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

        if (Schema::hasTable('mst_access_profiles') && Schema::hasTable('trs_access_profile_permissions')) {
            $viewerProfileId = DB::table('mst_access_profiles')
                ->where('access_profile_key', UserAccessProfile::Viewer->value)
                ->value('access_profile_id');

            if ($viewerProfileId) {
                DB::table('trs_access_profile_permissions')
                    ->where('access_profile_id', $viewerProfileId)
                    ->where('permission_name', PermissionCatalog::AssessmentsSelfAssess)
                    ->delete();
            }
        }

        if (Schema::hasTable('users') && Schema::hasTable('model_has_permissions')) {
            $authorizationService = app(UserAuthorizationService::class);
            User::query()
                ->where('role', UserRole::User->value)
                ->where('access_profile', UserAccessProfile::Viewer->value)
                ->get()
                ->each(fn (User $user) => $authorizationService->sync($user));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
