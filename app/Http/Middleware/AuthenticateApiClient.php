<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Beveiligt de facturatie-API met een Bearer-token in plaats van 2FA (TO 6.1).
 */
class AuthenticateApiClient
{
    /**
     * Zoekt de client bij het token (alleen de hash staat in de database); fout token geeft 401.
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
