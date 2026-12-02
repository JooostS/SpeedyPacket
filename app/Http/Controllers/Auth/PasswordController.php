<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PasswordController extends Controller
{
    /**
     * Het formulier om een nieuw wachtwoord te kiezen. Een gebruiker met een tijdelijk wachtwoord uit de uitnodiging
     * wordt hierheen gestuurd door de middleware EnsurePasswordChanged.
     * Gebruikt door: route GET /wachtwoord-wijzigen (password.change), view auth/change-password.
     */
    public function edit(): View
    {
        return view('auth.change-password');
    }

    /**
     * Slaat het nieuwe wachtwoord op en haalt de verplichting om het te wijzigen weg.
     * Gebruikt door: route PUT /wachtwoord-wijzigen (password.update).
     */
    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $request->user()->forceFill([
            'password' => $request->validated('password'),
            'must_change_password' => false,
        ])->save();

        return redirect()->route('start')->with('flash', 'Uw wachtwoord is gewijzigd.');
    }
}
