<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    /**
     * Postcode en telefoonnummer worden eerst genormaliseerd ("1234 ab" wordt "1234AB").
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'postcode' => strtoupper(str_replace(' ', '', (string) $this->input('postcode'))),
            'phone' => preg_replace('/[\s-]/', '', (string) $this->input('phone')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in([Role::SENDER, Role::RECIPIENT])],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'company_name' => ['required_if:role,'.Role::SENDER, 'nullable', 'string', 'max:100'],
            'street' => ['required', 'string', 'max:100'],
            'house_number' => ['required', 'max:10', 'regex:/^\d+[A-Za-z0-9\- ]*$/'],
            'postcode' => ['required', 'regex:/^[1-9]\d{3}[A-Z]{2}$/'],
            'city' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'regex:/^(0\d{9}|\+31\d{9})$/'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * Meldingen letterlijk uit het FO (par. 7.1).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.*' => 'Kies of u verzender of ontvanger bent.',
            'name.*' => 'Vul uw naam in.',
            'company_name.*' => 'Vul de bedrijfsnaam van uw webshop in.',
            'street.*' => 'Vul straat en huisnummer in.',
            'house_number.*' => 'Vul straat en huisnummer in.',
            'city.*' => 'Vul uw woonplaats in.',
            'postcode.*' => 'Postcode heeft het formaat 1234 AB.',
            'phone.*' => 'Vul een geldig telefoonnummer in.',
            'email.unique' => 'Dit e-mailadres is al in gebruik.',
            'email.*' => 'Vul een geldig e-mailadres in.',
            'password.confirmed' => 'De wachtwoorden komen niet overeen.',
            'password.*' => 'Kies minimaal 8 tekens.',
        ];
    }
}
