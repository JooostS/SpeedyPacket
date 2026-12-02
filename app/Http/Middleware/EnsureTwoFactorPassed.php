<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Houdt alle schermen dicht totdat de gebruiker in deze sessie de 2FA heeft doorlopen (BR-09).
 *
 * Gebruikt door: bijna alle routes in routes/web.php, als `two_factor` (alias in bootstrap/app.php).
 */
class EnsureTwoFactorPassed
{
    /**
     * Gebruik als `two_factor`, na `auth`. Zonder geslaagde 2FA in deze sessie is geen scherm bereikbaar (TO 2.1).
     *
     * Zo werkt het: TwoFactorController zet bij een goede code `two_factor_passed` in de sessie; ontbreekt die, dan
     * gaat de gebruiker naar /2fa.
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
