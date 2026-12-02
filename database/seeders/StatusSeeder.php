<?php

namespace Database\Seeders;

use App\Models\Status;
use Illuminate\Database\Seeder;

class StatusSeeder extends Seeder
{
    /**
     * De 25 statussen uit het statusdiagram (TO 3.1); de volgorde bepaalt sort_order.
     *
     * @var array<string, array{string, string}> code => [naam, fase]
     */
    private const STATUSES = [
        'ordered' => ['Besteld', 'sender'],
        'registered_at_sender' => ['Aangemeld bij verzender', 'sender'],
        'sender_packing' => ['Bij verzender inpakken', 'sender'],
        'sender_sorting' => ['Bij verzender sorteren', 'sender'],
        'sender_ready' => ['Verzender heeft het klaarstaan', 'sender'],
        'picked_up_at_sender' => ['Opgehaald bij verzender', 'sender'],

        'delivered_to_dc' => ['Bezorgd bij DC', 'distribution_center'],
        'registered_at_dc' => ['Aangemeld bij DC', 'distribution_center'],
        'sorting_at_dc' => ['Sorteren in DC', 'distribution_center'],
        'ready_at_dc' => ['Klaargezet bij DC', 'distribution_center'],
        'handed_to_courier' => ['Meegegeven aan koerier', 'distribution_center'],

        'delivered_to_collection_point' => ['Afgeleverd bij verzamelpunt provincie', 'collection_point'],
        'registered_at_province' => ['Aangemeld bij provincie', 'collection_point'],
        'sorting_at_province' => ['Sorteren provincie', 'collection_point'],
        'ready_for_courier' => ['Klaarzetten voor koerier', 'collection_point'],
        'handed_to_delivery_courier' => ['Meegegeven aan bezorgkoerier', 'collection_point'],

        'not_home_back_to_collection_point' => ['Niet thuis, terug naar verzamelpunt', 'delivery'],
        'delivered_to_neighbours' => ['Afgeleverd bij buren', 'delivery'],
        'delivered_to_customer' => ['Afgeleverd bij klant', 'delivery'],

        'read_by_billing' => ['Uitgelezen door facturatie', 'billing'],
        'completed' => ['Afgerond', 'billing'],

        'return_registered' => ['Retour aangemeld', 'return'],
        'return_received_at_dc' => ['Retour ontvangen in DC', 'return'],
        'return_sent_to_sender' => ['Retour verzonden naar verzender', 'return'],
        'return_delivered_to_sender' => ['Retour afgeleverd bij verzender', 'return'],
    ];

    public function run(): void
    {
        $order = 1;

        foreach (self::STATUSES as $code => [$name, $phase]) {
            Status::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'phase' => $phase, 'sort_order' => $order++],
            );
        }
    }
}
