<?php

namespace App\Http\Middleware;

use App\Models\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laat alleen bepaalde rollen toe, anders 403.
 */
class EnsureUserHasRole
{
    /**
     * Gebruik als `role:courier,dc_employee`. De beheerder mag altijd.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless($request->user()?->hasRole(Role::ADMIN, ...$roles), 403);

        return $next($request);
    }
}
