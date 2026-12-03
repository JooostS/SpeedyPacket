<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Houdt schermen dicht tot de 2FA in deze sessie is gelukt (BR-09).
 */
class EnsureTwoFactorPassed
{
    /**
     * Ontbreekt two_factor_passed in de sessie, dan naar /2fa. Gebruik als `two_factor`, na `auth`.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->get('two_factor_passed')) {
            return redirect()->route('two-factor');
        }

        return $next($request);
    }
}
