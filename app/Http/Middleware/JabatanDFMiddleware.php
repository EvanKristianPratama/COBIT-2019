<?php

namespace App\Http\Middleware;

use App\Services\CobitRole\CobitRoleAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits Design Factor pages by the user's COBIT roles (fallback: legacy `jabatan`).
 * Only admins may switch the check off (session flag set by `akses-df.toggle`).
 */
class JabatanDFMiddleware
{
    public function __construct(
        private readonly CobitRoleAccessService $cobitRoleAccess
    ) {
    }

    public function handle(Request $request, Closure $next, $df = null): Response
    {
        $user = $request->user();
        $validationEnabled = ! $user?->isAdmin() || session('jabatan_df_middleware_enabled', true);

        if ($validationEnabled && $df !== null && $user) {
            $allowedDF = $this->cobitRoleAccess->allowedDesignFactors($user);

            if (! in_array((int) $df, $allowedDF, true)) {
                if ($allowedDF === []) {
                    abort(403, 'Role COBIT / jabatan anda tidak memiliki akses Design Factor.');
                }

                $firstDF = $allowedDF[0];

                return redirect()->route('df'.$firstDF.'.form', ['id' => $firstDF])
                    ->with('jabatan_warning', 'Jabatan anda tidak memiliki akses ke halaman ini!');
            }
        }
        session(['show_alert' => true]);

        return $next($request);
    }
}
