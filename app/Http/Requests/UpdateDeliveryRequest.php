<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * De ontvanger wijzigt bezorgdatum en afleveradres (UC-13). Meer mag hij niet wijzigen (BR-06).
 */
class UpdateDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('package'));
    }

    /**
     * "3011 ef" wordt "3011EF", net als bij het aanmelden.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['postcode' => strtoupper(str_replace(' ', '', (string) $this->input('postcode')))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'delivery_date' => ['required', 'date', 'after_or_equal:today'],
            // straat en huisnummer in één veld; het huisnummer (met eventuele toevoeging) staat achteraan
            'street' => ['required', 'string', 'max:110', 'regex:/^.+\s\d+[A-Za-z0-9\-]*$/'],
            'postcode' => ['required', 'regex:/^[1-9]\d{3}[A-Z]{2}$/'],
            'city' => ['required', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'delivery_date.*' => 'Kies een datum vanaf vandaag.',
            'street.*' => 'Vul straat en huisnummer in.',
            'postcode.*' => 'Postcode heeft het formaat 1234 AB.',
            'city.*' => 'Vul de woonplaats in.',
        ];
    }
}
