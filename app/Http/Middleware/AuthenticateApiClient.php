<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Het facturatiesysteem identificeert zich met een Bearer-token, zonder 2FA van een persoon (TO 2.2 en 6.1).
 * Zonder geldig token wordt niets geleverd: HTTP 401.
 *
 * Gebruikt door: de routes van de facturatie-API in routes/api.php (geregistreerd in bootstrap/app.php).
 */
class AuthenticateApiClient
{
    /**
     * Zo werkt het: leest het Bearer-token uit de header, zoekt de API-client erbij (alleen de hash staat in de
     * database), noteert het gebruik en geeft de client door aan de controller. Is het token fout, dan volgt een 401.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $client = $token ? ApiClient::findByToken($token) : null;

        if (! $client) {
            return response()->json(['message' => 'Token ontbreekt of is ongeldig.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $client->update(['last_used_at' => now()]);
        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
