<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Testpakketten voor elke dag tot en met 8 december, zonder de bestaande data te wissen.
 * Gebruik: php artisan db:seed --class=WeekPackageSeeder
 */
class WeekPackageSeeder extends Seeder
{
    public function run(PackageSeeder $packages): void
    {
        $packages->setCommand($this->command);
        $packages->seedDays(Carbon::parse('2026-12-08'));
    }
}
