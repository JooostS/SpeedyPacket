<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Status;
use App\Models\StatusTransition;
use Illuminate\Database\Seeder;

class StatusTransitionSeeder extends Seeder
{
    /**
     * Toegestane overgangen uit het statusdiagram: [van, naar, rol].
     * Rol null = het systeem of de facturatie-API.
     *
     * @var array<int, array{string, string, string|null}>
     */
    private const NORMAL = [
        ['ordered', 'registered_at_sender', null],
        ['registered_at_sender', 'sender_packing', Role::SENDER],
        ['sender_packing', 'sender_sorting', Role::SENDER],
        ['sender_sorting', 'sender_ready', Role::SENDER],
        ['sender_ready', 'picked_up_at_sender', Role::COURIER],

        ['picked_up_at_sender', 'delivered_to_dc', Role::DC_EMPLOYEE],
        ['delivered_to_dc', 'registered_at_dc', Role::DC_EMPLOYEE],
        ['registered_at_dc', 'sorting_at_dc', Role::DC_EMPLOYEE],
        ['sorting_at_dc', 'ready_at_dc', Role::DC_EMPLOYEE],
        ['ready_at_dc', 'handed_to_courier', Role::DC_EMPLOYEE],

        ['handed_to_courier', 'delivered_to_collection_point', Role::DC_EMPLOYEE],
        ['delivered_to_collection_point', 'registered_at_province', Role::DC_EMPLOYEE],
        ['registered_at_province', 'sorting_at_province', Role::DC_EMPLOYEE],
        ['sorting_at_province', 'ready_for_courier', Role::DC_EMPLOYEE],
        ['ready_for_courier', 'handed_to_delivery_courier', Role::DC_EMPLOYEE],

        ['handed_to_delivery_courier', 'delivered_to_customer', Role::COURIER],
        ['handed_to_delivery_courier', 'delivered_to_neighbours', Role::COURIER],
        ['handed_to_delivery_courier', 'not_home_back_to_collection_point', Role::COURIER],
        // Nieuwe poging; het diagram toont alleen "nieuwe poging", het doel is een aanname.
        ['not_home_back_to_collection_point', 'ready_for_courier', Role::DC_EMPLOYEE],

        ['delivered_to_customer', 'read_by_billing', null],
        ['delivered_to_neighbours', 'read_by_billing', null],
        ['read_by_billing', 'completed', null],

        // Retour kan ook na facturatie (TO open punt 5); de termijn van 30 dagen controleert de service.
        ['delivered_to_customer', 'return_registered', Role::RECIPIENT],
        // Aanname: ook een pakket dat bij de buren is afgeleverd is afgeleverd (BR-03); het diagram noemt dit niet
        ['delivered_to_neighbours', 'return_registered', Role::RECIPIENT],
        ['read_by_billing', 'return_registered', Role::RECIPIENT],
        ['completed', 'return_registered', Role::RECIPIENT],
        ['return_registered', 'return_received_at_dc', Role::DC_EMPLOYEE],
        ['return_received_at_dc', 'return_sent_to_sender', Role::DC_EMPLOYEE],
        ['return_sent_to_sender', 'return_delivered_to_sender', Role::COURIER],
    ];

    /**
     * Terugstappen door de coördinator zijn alleen mogelijk tussen statussen in deze fases (TO 3.2).
     */
    private const CORRECTABLE_PHASES = ['distribution_center', 'collection_point', 'delivery'];

    public function run(): void
    {
        $statuses = Status::all()->keyBy('code');
        $roleIds = Role::pluck('id', 'name');

        StatusTransition::query()->delete();

        foreach (self::NORMAL as [$from, $to, $role]) {
            StatusTransition::create([
                'from_status_id' => $statuses[$from]->id,
                'to_status_id' => $statuses[$to]->id,
                'role_id' => $role ? $roleIds[$role] : null,
                'type' => 'normal',
            ]);

            $bothCorrectable = in_array($statuses[$from]->phase, self::CORRECTABLE_PHASES, true)
                && in_array($statuses[$to]->phase, self::CORRECTABLE_PHASES, true);
            $isForwardStep = $statuses[$to]->sort_order > $statuses[$from]->sort_order;

            if ($bothCorrectable && $isForwardStep) {
                StatusTransition::create([
                    'from_status_id' => $statuses[$to]->id,
                    'to_status_id' => $statuses[$from]->id,
                    'role_id' => $roleIds[Role::DC_COORDINATOR],
                    'type' => 'correction',
                ]);
            }
        }
    }
}
