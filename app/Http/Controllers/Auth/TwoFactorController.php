<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\TwoFactorRequest;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Het scherm waar de gebruiker na het inloggen zijn 2FA-code invult (of voor het eerst koppelt).
 * Zolang dit niet is gelukt, sturen alle andere pagina's de gebruiker hierheen (middleware EnsureTwoFactorPassed).
 */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    /**
     * Eerste keer: toon de sleutel en de herstelcodes om te koppelen. Daarna: vraag om de code.
     * Gebruikt door: route GET /2fa (two-factor), view auth/two-factor; na het inloggen en registreren.
     */
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($request->session()->get('two_factor_passed')) {
            return redirect()->route('start');
        }

        if ($user->hasTwoFactor()) {
            return view('auth.two-factor');
        }

        $recoveryCodes = $this->twoFactor->startSetup($user);

        return view('auth.two-factor', [
            'recoveryCodes' => $recoveryCodes,
            'secret' => $user->two_factor_secret,
            'otpauthUri' => $this->twoFactor->otpauthUri($user),
        ]);
    }

    /**
     * Controleert de ingevulde code. Is hij goed, dan onthoudt de sessie dat de 2FA is gelukt (two_factor_passed).
     * Gebruikt door: route POST /2fa (two-factor.store); maximaal 5 pogingen per minuut.
     */
    public function store(TwoFactorRequest $request): RedirectResponse
    {
        if (! $this->twoFactor->attempt($request->user(), trim($request->validated('code')))) {
            throw ValidationException::withMessages(['code' => 'Deze code is onjuist of verlopen.']);
        }

        $request->session()->put('two_factor_passed', true);

        return redirect()->intended(route('start'));
    }
}
