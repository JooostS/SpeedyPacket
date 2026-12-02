<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            Role::SENDER => 'Webshop die pakketten aanmeldt, labels print en de status volgt',
            Role::RECIPIENT => 'Klant die het pakket ontvangt, volgt, datum en adres wijzigt en retourneert',
            Role::DC_EMPLOYEE => 'Medewerker distributiecentrum: scant pakketten en raadpleegt gegevens',
            Role::DC_COORDINATOR => 'Leidt het distributiecentrum en bewerkt pakketgegevens (behalve datum en adres)',
            Role::COURIER => 'Bezorgt pakketten in een rayon en scant bij aflevering',
            Role::ADMIN => 'Beheert het systeem en alle gebruikers',
        ];

        foreach ($roles as $name => $description) {
            Role::updateOrCreate(['name' => $name], ['description' => $description]);
        }
    }
}
