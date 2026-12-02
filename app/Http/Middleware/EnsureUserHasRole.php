<?php

namespace App\Http\Middleware;

use App\Models\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laat een pagina alleen zien aan gebruikers met een van de genoemde rollen; anderen krijgen een 403.
 *
 * Gebruikt door: routes/web.php, bijvoorbeeld role:sender voor de pakketschermen (alias in bootstrap/app.php).
 */
class EnsureUserHasRole
{
    /**
     * Gebruik als `role:courier,dc_employee`. De beheerder mag overal bij (PvE: "alles").
     *
     * Zo werkt het: kijkt of de rol van de gebruiker in de lijst staat (of beheerder is); zo niet, dan volgt een 403.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless($request->user()?->hasRole(Role::ADMIN, ...$roles), 403);

        return $next($request);
    }
}
