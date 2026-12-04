<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Een gescande QR-token of een ingetypt pakketnummer. Het formaat wordt eerst gecontroleerd (TO 2.3).
 */
class ScanPackageRequest extends FormRequest
{
    /** Een pakketnummer ("SP-000123") of een QR-token van 32 tekens. */
    public const CODE_FORMAT = '/^(SP-\d{6,7}|[A-Za-z0-9]{32})$/';

    /**
     * "sp-000123" wordt "SP-000123"; een QR-token behoudt zijn hoofdletters.
     */
    public static function normalize(string $code): string
    {
        $code = trim($code);

        return preg_match('/^sp-\d+$/i', $code) ? strtoupper($code) : $code;
    }

    /**
     * Op het scanscherm niet terug naar het vorige pakket: de knop daarvan hoort niet bij een foute nieuwe code.
     */
    protected function getRedirectUrl(): string
    {
        return $this->routeIs('scan.store') ? route('scan') : parent::getRedirectUrl();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => self::normalize((string) $this->input('code'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'regex:'.self::CODE_FORMAT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.*' => 'Onbekend pakket.'];
    }
}
