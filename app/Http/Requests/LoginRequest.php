<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /** Aantal inlogpogingen per minuut (TO 2.2). */
    private const MAX_ATTEMPTS = 5;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Vul uw e-mailadres in.',
            'email.email' => 'Vul een geldig e-mailadres in.',
            'password.required' => 'Vul uw wachtwoord in.',
        ];
    }

    /**
     * Log in, of gooi altijd dezelfde neutrale melding: onbekend adres, fout
     * wachtwoord en gedeactiveerd account zijn van buiten niet te onderscheiden.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $key = Str::lower($this->string('email')).'|'.$this->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => 'Te veel inlogpogingen. Probeer het over '.RateLimiter::availableIn($key).' seconden opnieuw.',
            ]);
        }

        $credentials = [...$this->only('email', 'password'), 'is_active' => true];

        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages([
                'email' => 'E-mailadres of wachtwoord onjuist.',
            ]);
        }

        RateLimiter::clear($key);
    }
}
