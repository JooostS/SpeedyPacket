<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * De volgorde telt: statussen en overgangen hebben rollen en provincies nodig.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            ProvinceSeeder::class,
            PostcodeRangeSeeder::class,
            StorageLocationSeeder::class,
            PriceClassSeeder::class,
            StatusSeeder::class,
            StatusTransitionSeeder::class,
            UserSeeder::class,
            PackageSeeder::class,
        ]);
    }
}
