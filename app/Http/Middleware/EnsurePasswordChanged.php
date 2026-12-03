<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dwingt een eigen wachtwoord af na een tijdelijk wachtwoord (UC-35). Geldt voor alle webroutes.
 */
class EnsurePasswordChanged
{
    /**
     * Na de 2FA gaat elke pagina (behalve wachtwoord wijzigen en uitloggen) naar /wachtwoord-wijzigen.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->user()?->must_change_password
            && $request->session()->get('two_factor_passed')
            && ! $request->routeIs('password.*', 'logout')
        ) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
