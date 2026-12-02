<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Een gebruiker aanmaken of wijzigen als beheerder (UC-35 en UC-36). Dezelfde velden en meldingen als het
 * registreren, maar met elke rol, het rayon van de koerier en zonder wachtwoord (dat is tijdelijk of blijft staan).
 */
class SaveUserRequest extends RegisterRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['password']);

        return [
            ...$rules,
            'role' => ['required', Rule::exists('roles', 'name')],
            'province_id' => ['required_if:role,'.Role::COURIER, 'nullable', 'exists:provinces,id'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'role.*' => 'Kies een rol.',
            'province_id.*' => 'Kies het rayon (provincie) van de koerier.',
            'company_name.*' => 'Vul de bedrijfsnaam van de verzender in.',
            'name.*' => 'Vul de naam in.',
            'street.*' => 'Vul straat en huisnummer in.',
            'house_number.*' => 'Vul straat en huisnummer in.',
            'city.*' => 'Vul de woonplaats in.',
        ];
    }
}
