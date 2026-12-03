<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PasswordController extends Controller
{
    /**
     * Formulier voor een nieuw wachtwoord; verplicht na een tijdelijk wachtwoord. Route: GET /wachtwoord-wijzigen.
     */
    public function edit(): View
    {
        return view('auth.change-password');
    }

    /**
     * Slaat het nieuwe wachtwoord op en heft de verplichting op. Route: PUT /wachtwoord-wijzigen.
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
