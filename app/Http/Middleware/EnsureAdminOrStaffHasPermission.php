<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureAdminOrStaffHasPermission
{
    /**
     * Administrators keep their existing unrestricted access. A staff member
     * may enter only a management module explicitly assigned through RBAC.
     */
    public function handle(Request $request, Closure $next, string $permissions)
    {
        if ($request->user('admin')) {
            return $next($request);
        }

        $staff = $request->user('staff');
        $required = array_filter(explode('|', $permissions));

        if ($staff && $staff->hasAnyPermission($required)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'You do not have permission to perform this management action.',
            ], 403);
        }

        return response()->view('staff.errors.forbidden', [
            'staff' => $staff,
            'requiredPermissions' => $required,
        ], 403);
    }
}
