<?php

namespace Database\Seeders;

use App\Models\PriceClass;
use Illuminate\Database\Seeder;

class PriceClassSeeder extends Seeder
{
    /**
     * Voorbeeldtarieven in de richting van publieke pakkettarieven (PvE should have 1).
     * Beheer kan ze later aanpassen in het scherm Prijsklassen.
     */
    public function run(): void
    {
        $classes = [
            ['name' => 'Brievenbuspakje', 'max_weight_g' => 2000, 'max_dimension_cm' => 38, 'price' => 4.95],
            ['name' => 'Klein', 'max_weight_g' => 5000, 'max_dimension_cm' => 60, 'price' => 6.95],
            ['name' => 'Medium', 'max_weight_g' => 10000, 'max_dimension_cm' => 100, 'price' => 9.95],
            ['name' => 'Groot', 'max_weight_g' => 20000, 'max_dimension_cm' => 140, 'price' => 14.95],
            ['name' => 'Extra groot', 'max_weight_g' => 30000, 'max_dimension_cm' => 175, 'price' => 22.50],
        ];

        foreach ($classes as $class) {
            PriceClass::updateOrCreate(['max_weight_g' => $class['max_weight_g']], $class);
        }
    }
}
