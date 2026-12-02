<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    /**
     * Logt de gebruiker in en stuurt door naar het 2FA-scherm. Pas daarna zijn de andere pagina's bereikbaar.
     * Gebruikt door: route POST /inloggen (login.store), het inlogformulier.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        // 2FA geldt per login: een eerdere sessie in deze browser telt niet mee (BR-09)
        $request->session()->forget('two_factor_passed');
        $request->session()->regenerate();

        return redirect()->route('two-factor');
    }

    /**
     * Logt uit en maakt de sessie ongeldig. Gebruikt door: route POST /uitloggen (logout), de knop in het menu.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
