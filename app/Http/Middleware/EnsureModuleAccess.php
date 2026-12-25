<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    /**
     * Allow the request only if the user's role can access at least one of the given modules.
     */
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        foreach ($modules as $module) {
            if ($request->user()?->canAccessTab($module)) {
                return $next($request);
            }
        }

        abort(403, 'Your clinical role does not have permission for this action.');
    }
}
