<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Eén of meer pakketblokken (UC-04 en UC-07). Is één blok ongeldig, dan wordt er niets opgeslagen.
 */
class StorePackagesRequest extends FormRequest
{
    /**
     * Postcode en gewicht worden eerst genormaliseerd: "2801 ab" wordt "2801AB" en "2,4" wordt "2.4".
     */
    protected function prepareForValidation(): void
    {
        $blocks = $this->input('packages');

        $this->merge(['packages' => collect(is_array($blocks) ? $blocks : [])
            ->filter(fn (mixed $block) => is_array($block))
            ->map(fn (array $block) => [
                ...$block,
                'postcode' => strtoupper(str_replace(' ', '', (string) ($block['postcode'] ?? ''))),
                'weight_kg' => str_replace(',', '.', (string) ($block['weight_kg'] ?? '')),
            ])
            ->all()]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'packages' => ['required', 'array', 'min:1', 'max:25'],
            'packages.*.recipient_name' => ['required', 'string', 'min:2', 'max:100'],
            'packages.*.recipient_email' => ['required', 'email', 'max:255'],
            // straat en huisnummer in één veld; het huisnummer (met eventuele toevoeging) staat achteraan
            'packages.*.street' => ['required', 'string', 'max:110', 'regex:/^.+\s\d+[A-Za-z0-9\-]*$/'],
            'packages.*.postcode' => ['required', 'regex:/^[1-9]\d{3}[A-Z]{2}$/'],
            'packages.*.city' => ['required', 'string', 'max:60'],
            'packages.*.delivery_date' => ['required', 'date', 'after_or_equal:today'],
            'packages.*.weight_kg' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'packages.*.length_cm' => ['required', 'integer', 'min:1', 'max:1000'],
            'packages.*.width_cm' => ['required', 'integer', 'min:1', 'max:1000'],
            'packages.*.height_cm' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * Meldingen uit het FO (par. 7.1), zodat ze direct onder het veld staan.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'packages.required' => 'Meld minimaal één pakket aan.',
            'packages.*.recipient_name.*' => 'Vul de naam van de ontvanger in.',
            'packages.*.recipient_email.*' => 'Vul een geldig e-mailadres in.',
            'packages.*.street.*' => 'Vul straat en huisnummer in.',
            'packages.*.postcode.*' => 'Postcode heeft het formaat 1234 AB.',
            'packages.*.city.*' => 'Vul de woonplaats in.',
            'packages.*.delivery_date.*' => 'Kies een datum vanaf vandaag.',
            'packages.*.weight_kg.*' => 'Gewicht moet groter zijn dan 0 kg.',
            'packages.*.length_cm.*' => 'Vul de afmetingen in hele centimeters in.',
            'packages.*.width_cm.*' => 'Vul de afmetingen in hele centimeters in.',
            'packages.*.height_cm.*' => 'Vul de afmetingen in hele centimeters in.',
        ];
    }
}
