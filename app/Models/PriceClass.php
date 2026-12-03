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
     * Maximumgewicht in kilo's met komma ("2,5").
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
     * De goedkoopste klasse waar gewicht en grootste afmeting in passen, of null als het nergens past.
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
