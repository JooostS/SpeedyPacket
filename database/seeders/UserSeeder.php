<?php

namespace Database\Seeders;

use App\Models\Province;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * De 5 testaccounts uit PvE eis 9, plus een ontvanger voor de klantkant en 4 extra demo-accounts (10 in totaal). Alle accounts hebben het wachtwoord "Welkom123!".
 *
 * Het e-mailadres volgt uit de naam: eerste 3 letters van de voornaam + eerste 3 letters
 * van de achternaam (zonder tussenvoegsel), dus "Henk ten Aar" wordt henaar@speedypacket.nl.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $utrecht = Province::where('code', 'UT')->value('id');
        $zuidHolland = Province::where('code', 'ZH')->value('id');

        // [rol, voornaam, tussenvoegsel, achternaam, extra velden]; de eerste 6 zijn de accounts uit PvE eis 9
        $accounts = [
            [Role::DC_EMPLOYEE, 'Pieter', 'van', 'Dijk', []],
            [Role::DC_COORDINATOR, 'Anna', 'de', 'Vries', []],
            [Role::SENDER, 'Sanne', '', 'Bakker', ['company_name' => 'Bakker Webwinkel B.V.']],
            [Role::RECIPIENT, 'Lotte', '', 'Meijer', []],
            [Role::COURIER, 'Kees', 'ten', 'Brink', ['province_id' => $utrecht]],
            [Role::ADMIN, 'Ver', '', 'Stuur', []], // opdrachtgever dhr. V.E.R. Stuur
            // extra demo-accounts: tweede verzender, ontvanger en DC-medewerker, en een koerier in Zuid-Holland
            [Role::SENDER, 'Tim', '', 'Jansen', ['company_name' => 'Jansen Elektronica']],
            [Role::RECIPIENT, 'Emma', 'de', 'Boer', []],
            [Role::DC_EMPLOYEE, 'Bram', '', 'Smit', []],
            [Role::COURIER, 'Fatima', '', 'Yilmaz', ['province_id' => $zuidHolland]],
        ];

        foreach ($accounts as [$role, $firstName, $infix, $lastName, $extra]) {
            $email = strtolower(substr($firstName, 0, 3).substr($lastName, 0, 3)).'@speedypacket.nl';

            User::updateOrCreate(
                ['email' => $email],
                [
                    'role_id' => Role::where('name', $role)->value('id'),
                    'name' => trim("$firstName $infix $lastName"),
                    'password' => 'Welkom123!',
                    'phone' => '0612345678',
                    'street' => 'Transportweg',
                    'house_number' => '1',
                    'postcode' => '3542AA',
                    'city' => 'Utrecht',
                    'email_verified_at' => now(),
                    ...$extra,
                ],
            );
        }
    }
}
