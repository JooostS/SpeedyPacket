<?php

namespace Database\Seeders;

use App\Models\Province;
use Illuminate\Database\Seeder;

class ProvinceSeeder extends Seeder
{
    public function run(): void
    {
        $provinces = [
            'GR' => 'Groningen',
            'FR' => 'Friesland',
            'DR' => 'Drenthe',
            'OV' => 'Overijssel',
            'FL' => 'Flevoland',
            'GE' => 'Gelderland',
            'UT' => 'Utrecht',
            'NH' => 'Noord-Holland',
            'ZH' => 'Zuid-Holland',
            'ZE' => 'Zeeland',
            'NB' => 'Noord-Brabant',
            'LI' => 'Limburg',
        ];

        foreach ($provinces as $code => $name) {
            Province::updateOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
