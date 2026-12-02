<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'max_weight_g', 'max_dimension_cm', 'price'])]
class PriceClass extends Model
{
    /**
     * @return HasMany<Package, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    /**
     * Het maximumgewicht in kilo's met een decimale komma, bijvoorbeeld "2,5".
     * Gebruikt door: de views met de prijstabel (voorpagina en beheer).
     */
    public function maxWeightInKg(): string
    {
        return rtrim(rtrim(number_format($this->max_weight_g / 1000, 3, ',', ''), '0'), ',');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    /**
     * Goedkoopste prijsklasse waar gewicht (gram) en grootste afmeting (cm) in passen.
     * Geeft null terug als het pakket te zwaar of te groot is.
     *
     * Zo werkt het: zoekt de klassen waar het pakket in past en neemt de goedkoopste.
     * Gebruikt door: PackageService::sizeAndPrice (aanmelden en bewerken) en HomeController (prijscalculator).
     */
    public static function forPackage(int $weightInGrams, int $largestDimensionInCm): ?self
    {
        return static::query()
            ->where('max_weight_g', '>=', $weightInGrams)
            ->where('max_dimension_cm', '>=', $largestDimensionInCm)
            ->orderBy('price')
            ->first();
    }
}
