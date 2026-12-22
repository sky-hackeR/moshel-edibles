<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureStaffHasPermission
{
    public function handle(Request $request, Closure $next, string $permissions)
    {
        $staff = $request->user('staff');
        $required = array_filter(explode('|', $permissions));

        if (!$staff || !$staff->hasAnyPermission($required)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'You do not have permission to perform this staff action.',
                ], 403);
            }

            return response()->view('staff.errors.forbidden', [
                'staff' => $staff,
                'requiredPermissions' => $required,
            ], 403);
        }

        return $next($request);
    }
}
