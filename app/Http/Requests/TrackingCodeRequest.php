<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * De track-and-tracecode die de ontvanger intypt (UC-11 stap 1): 12 tekens, hoofdletters.
 */
class TrackingCodeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'alpha_num', 'size:12']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.*' => 'Onbekende code.'];
    }
}
