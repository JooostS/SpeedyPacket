<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Handmatig de status van een pakket vastleggen als scannen niet kan (UC-18).
 */
class ManualStatusRequest extends ScanPackageRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['required', 'string', 'exists:statuses,code'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'status.*' => 'Deze statuswijziging is niet toegestaan.'];
    }
}
