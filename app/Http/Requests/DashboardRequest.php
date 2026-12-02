<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * De periode van het dashboard (UC-42 stap 3): standaard de laatste 30 dagen, hooguit een jaar.
 */
class DashboardRequest extends FormRequest
{
    private const DEFAULT_DAYS = 30;

    private const MAX_DAYS = 366;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date', 'before_or_equal:today'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.*' => 'Kies een geldige begindatum, niet in de toekomst.',
            'to.*' => 'Kies een einddatum vanaf de begindatum, niet in de toekomst.',
        ];
    }

    public function from(): Carbon
    {
        return $this->date('from') ?? $this->to()->subDays(self::DEFAULT_DAYS - 1)->startOfDay();
    }

    public function to(): Carbon
    {
        return $this->date('to') ?? today();
    }

    /**
     * De periode is bij te lang niet meer te lezen in het diagram, dus die wordt ingekort tot het einde.
     */
    public function boundedFrom(): Carbon
    {
        return $this->from()->max($this->to()->subDays(self::MAX_DAYS - 1)->startOfDay());
    }
}
