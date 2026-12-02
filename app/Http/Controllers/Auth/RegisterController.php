<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class RegisterController extends Controller
{
    /**
     * Maakt een nieuw account (verzender of ontvanger), logt de gebruiker in en stuurt door naar de 2FA-koppeling.
     * Gebruikt door: route POST /registreren (register.store), het registratieformulier.
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = User::create([
            ...Arr::except($data, 'role'),
            'role_id' => Role::where('name', $data['role'])->firstOrFail()->id,
        ]);

        Auth::login($user);
        // 2FA geldt per login: een eerdere sessie in deze browser telt niet mee (BR-09)
        $request->session()->forget('two_factor_passed');
        $request->session()->regenerate();

        return redirect()->route('two-factor');
    }
}
