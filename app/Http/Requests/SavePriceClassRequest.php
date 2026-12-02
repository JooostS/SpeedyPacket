<?php

namespace App\Http\Requests;

use App\Models\PriceClass;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Een prijsklasse toevoegen of wijzigen (UC-43). Of de klassen op elkaar aansluiten controleert de PriceClassService.
 */
class SavePriceClassRequest extends FormRequest
{
    /**
     * Een decimale komma ("2,5" kg of "6,95" euro) wordt een punt.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'max_weight_kg' => str_replace(',', '.', (string) $this->input('max_weight_kg')),
            'price' => str_replace(',', '.', (string) $this->input('price')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:50'],
            'max_weight_kg' => [
                'required', 'numeric', 'gt:0', 'max:1000',
                // gram in de database, kilo in het formulier
                fn (string $attribute, mixed $value, Closure $fail) => PriceClass::where('max_weight_g', (int) round((float) $value * 1000))
                    ->when($this->route('priceClass'), fn ($query, PriceClass $current) => $query->whereKeyNot($current->id))
                    ->exists() ? $fail('Er is al een klasse met dit maximumgewicht.') : null,
            ],
            'max_dimension_cm' => ['required', 'integer', 'min:1', 'max:1000'],
            'price' => ['required', 'numeric', 'gt:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.*' => 'Vul een naam van 2 tot 50 tekens in.',
            'max_weight_kg.required' => 'Vul het maximumgewicht in kilo in.',
            'max_weight_kg.numeric' => 'Het maximumgewicht moet groter zijn dan 0 kg.',
            'max_weight_kg.gt' => 'Het maximumgewicht moet groter zijn dan 0 kg.',
            'max_weight_kg.max' => 'Het maximumgewicht is hoogstens 1000 kg.',
            'max_dimension_cm.*' => 'Vul de grootste afmeting in hele centimeters in.',
            'price.*' => 'Vul een prijs groter dan € 0,00 in.',
        ];
    }
}
