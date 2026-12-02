<?php

namespace App\Providers;

use App\Enums\UserAccessProfile;
use App\Models\Assessment;
use App\Models\MstEval;
use App\Models\User;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Run before Spatie's callback so legacy direct/role write grants never apply to read-only Auditee accounts.
        $this->app->booting(function (): void {
            Gate::before(function (User $user, string $ability): ?bool {
                if ($user->isAdmin() || ! $user->accessProfileEnum()?->isReadOnly()) {
                    return null;
                }

                if ($user->requiresAdminApproval()) {
                    return false;
                }

                if (in_array($ability, PermissionCatalog::readOnlyBlocked(), true)) {
                    return false;
                }

                return null;
            });
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'user' => User::class,
            'assessment' => Assessment::class,
            'evaluation' => MstEval::class,
        ]);
    }
}
