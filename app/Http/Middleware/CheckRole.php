<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles)
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $userRole = Auth::user()->role;

        // `operator_president` and `toda_president` are the same business role.
        // Accept either name wherever president access is required.
        $roles = collect($roles)
            ->flatMap(fn ($role) => $role === 'operator_president' ? ['operator_president', 'toda_president'] : [$role])
            ->unique()
            ->values()
            ->all();
        $userRoleMatches = $userRole === 'toda_president' ? ['operator_president', 'toda_president'] : [$userRole];

        // Superadmin can access staff (superadmin/TFRB officer) routes, but must
        // NOT bypass operator or TODA-president scoped routes: a superadmin has no
        // operator/president profile, and those pages rely on role-specific data.
        if ($userRole === 'superadmin') {
            $staffRoles = ['superadmin', 'tfrb_officer'];
            $scopedRoles = ['operator', 'operator_president', 'toda_president'];
            if (array_intersect($roles, $staffRoles) && ! array_intersect($roles, $scopedRoles)) {
                return $next($request);
            }
        }

        if (! array_intersect($userRoleMatches, $roles)) {
            abort(403, 'Unauthorized access.');
        }

        return $next($request);
    }
}