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
     * Logt in en stuurt door naar de 2FA. Route: POST /inloggen.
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
     * Logt uit en maakt de sessie ongeldig. Route: POST /uitloggen.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
