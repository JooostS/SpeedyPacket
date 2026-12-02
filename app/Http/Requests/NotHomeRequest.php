<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Niet thuis: de gescande QR-code en wat de koerier met het pakket doet (UC-31).
 */
class NotHomeRequest extends ScanPackageRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'choice' => ['required', 'in:neighbours,back'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'choice.*' => 'Kies of het pakket bij de buren is afgeleverd of terug gaat naar het verzamelpunt.'];
    }
}
