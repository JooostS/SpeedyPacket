<?php

namespace App\Http\Requests;

use App\Models\PackageReturn;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * De reden van een retour (UC-15 stap 1).
 */
class StorePackageReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('package'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(array_keys(PackageReturn::REASONS))],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.*' => 'Kies een reden voor de retour.',
            'remarks.*' => 'De opmerking mag maximaal 255 tekens bevatten.',
        ];
    }
}
