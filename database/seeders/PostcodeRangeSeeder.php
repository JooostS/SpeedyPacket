<?php

namespace Database\Seeders;

use App\Models\PostcodeRange;
use App\Models\Province;
use Illuminate\Database\Seeder;

class PostcodeRangeSeeder extends Seeder
{
    /**
     * Vereenvoudigde indeling van de 4 cijfers van de postcode (1000-9999) per provincie.
     * De reeksen sluiten op elkaar aan, zodat elke postcode precies één provincie heeft.
     * Gemeentegrenzen kloppen niet overal; voor het project is dit voldoende.
     *
     * @var array<string, array<int, array{int, int}>>
     */
    private const RANGES = [
        'NH' => [[1000, 1299], [1380, 2199]],
        'FL' => [[1300, 1379], [8200, 8259], [8300, 8329]],
        'ZH' => [[2200, 3399], [4200, 4299]],
        'UT' => [[3400, 3999]],
        'GE' => [[4000, 4199], [6500, 7399]],
        'ZE' => [[4300, 4599]],
        'NB' => [[4600, 5799]],
        'LI' => [[5800, 6499]],
        'OV' => [[7400, 7699], [8000, 8199], [8260, 8299], [8330, 8399]],
        'DR' => [[7700, 7999], [9300, 9479]],
        'FR' => [[8400, 9299]],
        'GR' => [[9480, 9999]],
    ];

    public function run(): void
    {
        PostcodeRange::query()->delete();

        foreach (self::RANGES as $code => $ranges) {
            $province = Province::where('code', $code)->firstOrFail();

            foreach ($ranges as [$from, $to]) {
                $province->postcodeRanges()->create(['postcode_from' => $from, 'postcode_to' => $to]);
            }
        }
    }
}
