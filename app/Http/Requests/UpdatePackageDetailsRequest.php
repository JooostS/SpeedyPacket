<?php

namespace App\Http\Requests;

use App\Models\StorageLocation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pakketgegevens bewerken door de DC-coördinator (UC-22). Bezorgdatum en afleveradres staan hier niet bij:
 * wat niet in de regels staat, komt ook niet in validated().
 */
class UpdatePackageDetailsRequest extends FormRequest
{
    /**
     * Het gewicht met een komma ("1,8") wordt "1.8".
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['weight_kg' => str_replace(',', '.', (string) $this->input('weight_kg'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'weight_kg' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'length_cm' => ['required', 'integer', 'min:1', 'max:1000'],
            'width_cm' => ['required', 'integer', 'min:1', 'max:1000'],
            'height_cm' => ['required', 'integer', 'min:1', 'max:1000'],
            'province_id' => ['required', 'exists:provinces,id'],
            'storage_location_id' => [
                'nullable',
                'exists:storage_locations,id',
                Rule::unique('packages', 'storage_location_id')->ignore($this->route('package')),
                fn (string $attribute, mixed $value, \Closure $fail) => $this->locationBelongsToProvince($value) ?: $fail('Deze plek hoort bij een andere provincie.'),
            ],
            'status' => ['nullable', 'string', 'exists:statuses,code'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'weight_kg.*' => 'Gewicht moet groter zijn dan 0 kg.',
            'length_cm.*' => 'Vul de afmetingen in hele centimeters in.',
            'width_cm.*' => 'Vul de afmetingen in hele centimeters in.',
            'height_cm.*' => 'Vul de afmetingen in hele centimeters in.',
            'province_id.*' => 'Kies een provincie.',
            'storage_location_id.unique' => 'Deze plek is al in gebruik.',
            'storage_location_id.exists' => 'Kies een bestaande plek.',
            'status.*' => 'Deze statuswijziging is niet toegestaan.',
            'reason.max' => 'De reden is te lang.',
        ];
    }

    private function locationBelongsToProvince(mixed $locationId): bool
    {
        return blank($locationId)
            || StorageLocation::whereKey($locationId)->where('province_id', $this->integer('province_id'))->exists();
    }
}
