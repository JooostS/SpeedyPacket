<?php

namespace App\Services;

use App\Models\Package;
use App\Models\PriceClass;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * De prijstabel beheren (UC-43). Een pakket krijgt de goedkoopste klasse waar het in past (PriceClass::forPackage),
 * dus de klassen moeten netjes op elkaar aansluiten: zwaarder betekent ook groter en duurder.
 *
 * Gebruikt door: Admin\PriceClassController (schermen onder /beheer/prijsklassen).
 */
class PriceClassService
{
    /**
     * Maakt een prijsklasse of wijzigt hem (UC-43).
     *
     * Zo werkt het: het gewicht gaat van kilo's naar gram, de klasse wordt opgeslagen en daarna wordt de hele tabel
     * gecontroleerd. Klopt die niet, dan draait de transactie terug en is er niets veranderd.
     * Gebruikt door: Admin\PriceClassController::store en update.
     *
     * @param  array{name: string, max_weight_kg: numeric-string|float|int, max_dimension_cm: int|string, price: numeric-string|float|int}  $data
     *
     * @throws ValidationException als de klassen elkaar overlappen of er een gat ontstaat; er wordt dan niets opgeslagen
     */
    public function save(?PriceClass $priceClass, array $data): PriceClass
    {
        return DB::transaction(function () use ($priceClass, $data) {
            $priceClass ??= new PriceClass;

            $priceClass->fill([
                'name' => $data['name'],
                'max_weight_g' => (int) round((float) $data['max_weight_kg'] * 1000),
                'max_dimension_cm' => (int) $data['max_dimension_cm'],
                'price' => $data['price'],
            ])->save();

            $this->assertTableIsConsistent();

            return $priceClass;
        });
    }

    /**
     * Bestaande pakketten bewaren hun klasse en prijs, dus een klasse in gebruik blijft staan.
     *
     * Zo werkt het: weigert te verwijderen als een pakket de klasse gebruikt of als het de laatste klasse is.
     * Gebruikt door: Admin\PriceClassController::destroy.
     *
     * @throws ValidationException als de klasse in gebruik is of de laatste klasse is
     */
    public function delete(PriceClass $priceClass): void
    {
        if (Package::where('price_class_id', $priceClass->id)->exists()) {
            throw ValidationException::withMessages(['price_class' => 'Deze klasse is in gebruik door pakketten en kan niet worden verwijderd. Pas hem liever aan.']);
        }

        if (PriceClass::count() === 1) {
            throw ValidationException::withMessages(['price_class' => 'Dit is de laatste klasse. Zonder prijsklassen kan niemand een pakket aanmelden.']);
        }

        $priceClass->delete();
    }

    /**
     * Van licht naar zwaar mag de maximale afmeting niet krimpen (anders valt een pakket tussen de klassen door)
     * en moet de prijs stijgen (anders is een zwaardere klasse goedkoper).
     *
     * Zo werkt het: loopt alle klassen van licht naar zwaar langs en vergelijkt elke klasse met de vorige.
     * Gebruikt door: save().
     *
     * @throws ValidationException
     */
    private function assertTableIsConsistent(): void
    {
        $previous = null;

        foreach (PriceClass::orderBy('max_weight_g')->get() as $class) {
            if ($previous && $class->max_dimension_cm < $previous->max_dimension_cm) {
                throw ValidationException::withMessages([
                    'max_dimension_cm' => "Gat in de tabel: klasse {$class->name} (tot {$this->kg($class)} kg, {$class->max_dimension_cm} cm) is kleiner dan {$previous->name} (tot {$this->kg($previous)} kg, {$previous->max_dimension_cm} cm). Een pakket van meer dan {$this->kg($previous)} kg en {$previous->max_dimension_cm} cm past dan nergens in.",
                ]);
            }

            if ($previous && (float) $class->price <= (float) $previous->price) {
                throw ValidationException::withMessages([
                    'price' => "Overlap in de tabel: klasse {$class->name} (tot {$this->kg($class)} kg) moet duurder zijn dan {$previous->name} (tot {$this->kg($previous)} kg, € ".number_format((float) $previous->price, 2, ',', '.').').',
                ]);
            }

            $previous = $class;
        }
    }

    /**
     * Maximumgewicht van een klasse in kilo's met een komma ("2,5"), voor de foutmeldingen.
     * Gebruikt door: assertTableIsConsistent().
     */
    private function kg(PriceClass $class): string
    {
        return rtrim(rtrim(number_format($class->max_weight_g / 1000, 3, ',', ''), '0'), ',');
    }
}
