<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * De volgorde van de bezorgstops, zoals de koerier ze sleepte (UC-26).
 */
class UpdateStopOrderRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stops' => ['required', 'array'],
            'stops.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $message = 'De volgorde is ongeldig. Open de volgorde opnieuw.';

        return ['stops.required' => $message, 'stops.array' => $message, 'stops.*' => $message];
    }
}
