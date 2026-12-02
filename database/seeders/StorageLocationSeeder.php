<?php

namespace Database\Seeders;

use App\Models\Province;
use App\Models\StorageLocation;
use Illuminate\Database\Seeder;

class StorageLocationSeeder extends Seeder
{
    private const SPOTS_PER_PROVINCE = 10;

    public function run(): void
    {
        foreach (Province::all() as $province) {
            foreach (range(1, self::SPOTS_PER_PROVINCE) as $number) {
                StorageLocation::updateOrCreate(
                    ['label' => sprintf('%s-%02d', $province->code, $number)],
                    ['province_id' => $province->id, 'location_type' => 'distribution_center'],
                );
            }
        }
    }
}
