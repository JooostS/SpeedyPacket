<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * De prijscalculator op de startpagina: gewicht en langste zijde, beide leeg of beide ingevuld.
 */
class PriceQuoteRequest extends FormRequest
{
    /** Bij een fout terug naar de calculator, niet naar de bovenkant van de pagina. */
    protected $redirect = '/#prijzen';

    /**
     * Een decimale komma ("2,4" kg) wordt een punt.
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
            'weight_kg' => ['nullable', 'required_with:longest_cm', 'numeric', 'gt:0', 'max:1000'],
            'longest_cm' => ['nullable', 'required_with:weight_kg', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'weight_kg.*' => 'Vul het gewicht in kilo in, groter dan 0.',
            'longest_cm.*' => 'Vul de langste zijde in hele centimeters in.',
        ];
    }
}
