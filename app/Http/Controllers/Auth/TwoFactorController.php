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
 * Het 2FA-scherm na het inloggen. Zonder geslaagde 2FA is geen andere pagina bereikbaar.
 */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    /**
     * Eerste keer: sleutel en herstelcodes om te koppelen. Daarna: alleen de code vragen. Route: GET /2fa.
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

        // De codes blijven versleuteld in de sessie tot de koppeling is bevestigd, anders maakt elke herlaad
        // (ook na een typfout) nieuwe codes. De sleutel bevat het gebruikers-id: een ander ziet ze niet.
        $key = "recovery_codes.{$user->id}";

        if (! $request->session()->has($key)) {
            $request->session()->put($key, encrypt($this->twoFactor->startSetup($user)));
        }

        return view('auth.two-factor', [
            'recoveryCodes' => decrypt($request->session()->get($key)),
            'secret' => $user->two_factor_secret,
            'otpauthUri' => $this->twoFactor->otpauthUri($user),
        ]);
    }

    /**
     * Controleert de code en zet two_factor_passed in de sessie. Route: POST /2fa (max. 5 per minuut).
     */
    public function store(TwoFactorRequest $request): RedirectResponse
    {
        if (! $this->twoFactor->attempt($request->user(), trim($request->validated('code')))) {
            throw ValidationException::withMessages(['code' => 'Deze code is onjuist of verlopen.']);
        }

        $request->session()->forget('recovery_codes');
        $request->session()->put('two_factor_passed', true);

        return redirect()->intended(route('start'));
    }
}
