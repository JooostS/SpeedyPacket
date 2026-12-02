<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Een gebruiker met een tijdelijk wachtwoord kiest eerst een eigen wachtwoord, na de 2FA (UC-35 stap 4).
 *
 * Gebruikt door: alle webroutes, geregistreerd in bootstrap/app.php.
 */
class EnsurePasswordChanged
{
    /**
     * Zo werkt het: heeft de gebruiker een tijdelijk wachtwoord en is de 2FA gelukt, dan gaat elke pagina (behalve het
     * wachtwoordscherm en uitloggen) naar /wachtwoord-wijzigen.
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
