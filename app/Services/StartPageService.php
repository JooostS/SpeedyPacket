<?php

namespace App\Services;

use App\Models\Package;
use App\Models\Province;
use App\Models\Role;
use App\Models\TrafficReport;
use App\Models\User;

/**
 * De cijfers voor het startscherm, per rol.
 *
 * Gebruikt door: StartController.
 */
class StartPageService
{
    public function __construct(private BillingService $billing, private DeliveryRoundService $rounds) {}

    /**
     * Kiest op basis van de rol de view en de bijbehorende gegevens.
     *
     * @return array{string, array<string, mixed>} de naam van de view in resources/views/start en zijn gegevens
     */
    public function for(User $user): array
    {
        return match (true) {
            $user->hasRole(Role::SENDER) => ['sender', $this->sender($user)],
            $user->hasRole(Role::RECIPIENT) => ['recipient', $this->recipient($user)],
            $user->hasRole(Role::DC_EMPLOYEE, Role::DC_COORDINATOR) => ['dc', $this->distributionCenter()],
            $user->hasRole(Role::COURIER) => ['courier', $this->courier($user)],
            default => ['admin', $this->admin()],
        };
    }

    /**
     * Verzender: aantallen per fase en de 5 nieuwste pakketten.
     */
    private function sender(User $user): array
    {
        $packages = fn () => Package::query()->whereBelongsTo($user, 'sender');
        $preparing = $packages()->preparing()->count();

        return [
            'counts' => [
                'prepare' => $preparing,
                'transit' => $packages()->underway()->count() - $preparing,
                'delivered' => $packages()->delivered()->count(),
                'return' => $packages()->returning()->count(),
            ],
            'recent' => $packages()->with('status')->latest('id')->limit(5)->get(),
        ];
    }

    /**
     * Ontvanger: aantallen, pakketten onderweg, wat nog retour mag en de laatste retouren.
     */
    private function recipient(User $user): array
    {
        $packages = fn () => Package::query()->with('status', 'sender')->forRecipient($user);

        // retour kan nog 30 dagen na de aflevering; alleen pakketten waarvoor die termijn loopt en nog geen retour is aangemeld
        $returnable = $packages()->delivered()->doesntHave('packageReturn')->latest('id')->limit(30)->get()
            ->map(fn (Package $package) => ['package' => $package, 'deadline' => $package->returnDeadline()])
            ->filter(fn (array $item) => $item['deadline'] && ! $item['deadline']->copy()->endOfDay()->isPast())
            ->take(3);

        return [
            'counts' => [
                'transit' => $packages()->underway()->count(),
                'delivered' => $packages()->delivered()->count(),
                'return' => $packages()->returning()->count(),
            ],
            'transit' => $packages()->underway()->orderBy('delivery_date')->get(),
            'returnable' => $returnable,
            'returns' => $packages()->returning()->latest('id')->limit(3)->get(),
        ];
    }

    /**
     * DC: aantallen per status en bezette opslagplekken per provincie.
     */
    private function distributionCenter(): array
    {
        $count = fn (string $column, string ...$values) => Package::query()
            ->whereRelation('status', fn ($status) => $status->whereIn($column, $values))
            ->count();

        return [
            'counts' => [
                'incoming' => $count('code', 'picked_up_at_sender'),
                'in_dc' => $count('phase', 'distribution_center'),
                'at_province' => $count('phase', 'collection_point'),
                'returns' => $count('code', 'return_registered', 'return_received_at_dc'),
            ],
            'provinces' => Province::query()
                ->withCount(['storageLocations', 'storageLocations as occupied_count' => fn ($location) => $location->whereHas('package')])
                ->orderBy('name')
                ->get(),
        ];
    }

    /**
     * Koerier: de ronde van vandaag en het verkeer in zijn rayon.
     */
    private function courier(User $user): array
    {
        $province = $user->province;
        $round = $this->rounds->findToday($user);
        $stops = $round ? $round->stops()->with('package')->get() : collect();
        $reports = $province ? TrafficReport::forProvince($province)->active()->get() : null;

        return [
            'province' => $province,
            'round' => $round,
            // zonder ronde: het aantal pakketten dat vandaag klaarstaat
            'total' => $round ? $stops->count() : $this->rounds->readyPackages($user)->count(),
            'done' => $stops->filter->isCompleted()->count(),
            'next' => $stops->first(fn ($stop) => ! $stop->isCompleted()),
            'traffic' => $reports ? [
                'all' => $reports->count(),
                'serious' => $reports->whereIn('type', ['accident', 'closure'])->count(),
            ] : null,
        ];
    }

    /**
     * Beheerder: actieve gebruikers, gebruikers zonder 2FA en nog te factureren pakketten.
     */
    private function admin(): array
    {
        $activeUsers = fn () => User::query()->where('is_active', true);

        return [
            'users' => $activeUsers()->count(),
            'withoutTwoFactor' => $activeUsers()->whereNull('two_factor_confirmed_at')->count(),
            'unbilled' => $this->billing->pendingPackages()->count(),
        ];
    }
}
