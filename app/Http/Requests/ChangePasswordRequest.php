<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;

/**
 * Een eigen wachtwoord kiezen in plaats van het tijdelijke wachtwoord uit de uitnodiging (UC-35 stap 4).
 */
class ChangePasswordRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => [
                'required', 'string', 'min:8', 'confirmed',
                fn (string $attribute, mixed $value, Closure $fail) => Hash::check($value, $this->user()->password)
                    ? $fail('Kies een ander wachtwoord dan het tijdelijke wachtwoord.')
                    : null,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.confirmed' => 'De wachtwoorden komen niet overeen.',
            'password.required' => 'Kies minimaal 8 tekens.',
            'password.min' => 'Kies minimaal 8 tekens.',
        ];
    }
}
