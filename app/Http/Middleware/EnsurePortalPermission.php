<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side gate for admin portal areas. Administrators pass every check;
 * staff accounts pass only for permissions an administrator granted them.
 * Usage: ->middleware('permission:consultations') or 'permission:portal' for any portal access.
 */
class EnsurePortalPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        $allowed = $user !== null && ($permission === 'portal'
            ? $user->canAccessAdminPortal()
            : $user->hasPermission($permission));

        abort_unless($allowed, 403);

        return $next($request);
    }
}
