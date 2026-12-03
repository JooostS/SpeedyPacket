<?php

namespace App\Services;

use App\Models\Package;
use App\Models\PackageReturn;
use App\Models\StatusLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * De cijfers van het dashboard (UC-42): pakketten per dag, afleversnelheid en breuk.
 *
 * Gebruikt door: StartController (beheerder en DC-coördinator).
 */
class DashboardService
{
    /**
     * Over de gekozen periode: aanmeldingen per dag, gemiddelde tijd van aanmelden tot eerste aflevering en het
     * percentage retouren met reden "beschadigd".
     *
     * @return array{perDay: Collection<string, int>, total: int, delivered: int, averageDeliveryMinutes: ?int, damagedReturns: int, breakagePercentage: ?float}
     */
    public function figures(Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();

        // aangemeld in de periode, ook de dagen zonder pakketten, voor het staafdiagram
        $counts = Package::query()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('date(created_at) as day, count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $perDay = collect($start->daysUntil($end))
            ->mapWithKeys(fn (Carbon $day) => [$day->toDateString() => (int) ($counts[$day->toDateString()] ?? 0)]);

        // afgeleverd in de periode: de eerste aflevering telt, ook als een pakket daarna retour gaat
        $deliveries = StatusLog::query()
            ->whereHas('status', fn ($status) => $status->whereIn('code', ['delivered_to_customer', 'delivered_to_neighbours']))
            ->whereBetween('created_at', [$start, $end])
            ->with('package:id,created_at')
            ->orderBy('id')
            ->get()
            ->unique('package_id');

        $averageMinutes = $deliveries->isEmpty()
            ? null
            : (int) round($deliveries->avg(fn (StatusLog $log) => $log->package->created_at->diffInMinutes($log->created_at, true)));

        // ponytail: breuk = retouren met reden "beschadigd" in de periode ten opzichte van de aflevering in de periode (TO open punt 4)
        $damaged = PackageReturn::where('reason', 'damaged')->whereBetween('created_at', [$start, $end])->count();

        return [
            'perDay' => $perDay,
            'total' => $perDay->sum(),
            'delivered' => $deliveries->count(),
            'averageDeliveryMinutes' => $averageMinutes,
            'damagedReturns' => $damaged,
            'breakagePercentage' => $deliveries->isEmpty() ? null : round($damaged / $deliveries->count() * 100, 1),
        ];
    }
}
