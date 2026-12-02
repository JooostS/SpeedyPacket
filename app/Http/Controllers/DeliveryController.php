<?php

namespace App\Http\Controllers;

use App\Exceptions\DeliveryRoundException;
use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Requests\NotHomeRequest;
use App\Http\Requests\ScanPackageRequest;
use App\Models\DeliveryStop;
use App\Services\DeliveryRoundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Een pakket afleveren of niet thuis melden bij een stop (S-18, S-19, UC-30 en UC-31).
 */
class DeliveryController extends Controller
{
    public function __construct(private DeliveryRoundService $rounds) {}

    /**
     * Het scherm waar de koerier de QR-code van het pakket scant om af te leveren.
     * Gebruikt door: route GET /koerier/stops/{stop}/afleveren (courier.deliver), view courier/deliver.
     */
    public function create(DeliveryStop $stop): View
    {
        return view('courier.deliver', ['stop' => $stop->load('package', 'round')]);
    }

    /**
     * Rondt de stop af als "Afgeleverd bij klant". Gebruikt door: route POST /koerier/stops/{stop}/afleveren.
     */
    public function store(ScanPackageRequest $request, DeliveryStop $stop): RedirectResponse
    {
        return $this->complete($request, $stop, 'delivered_to_customer');
    }

    /**
     * Het scherm "Niet thuis": de koerier kiest buren of terug naar het verzamelpunt.
     * Gebruikt door: route GET /koerier/stops/{stop}/niet-thuis (courier.not-home), view courier/not-home.
     */
    public function notHome(DeliveryStop $stop): View
    {
        return view('courier.not-home', ['stop' => $stop->load('package', 'round')]);
    }

    /**
     * Rondt de stop af als "Bij de buren" of "Niet thuis, terug naar verzamelpunt", afhankelijk van de keuze.
     * Gebruikt door: route POST /koerier/stops/{stop}/niet-thuis (courier.not-home.store).
     */
    public function storeNotHome(NotHomeRequest $request, DeliveryStop $stop): RedirectResponse
    {
        $status = $request->validated('choice') === 'neighbours' ? 'delivered_to_neighbours' : 'not_home_back_to_collection_point';

        return $this->complete($request, $stop, $status);
    }

    /**
     * Legt de afronding van de stop vast en toont daarna de volgende stop (UC-30 stap 5).
     *
     * Zo werkt het: DeliveryRoundService::complete controleert de QR-code en zet de status; daarna gaat de koerier naar
     * de volgende open stop, of terug naar de lijst als er geen meer is.
     * Gebruikt door: store() en storeNotHome().
     */
    private function complete(ScanPackageRequest $request, DeliveryStop $stop, string $statusCode): RedirectResponse
    {
        try {
            $this->rounds->complete($stop, $statusCode, $request->user(), $request->validated('code'));
        } catch (StatusTransitionNotAllowed|DeliveryRoundException $exception) {
            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        $package = $stop->package()->with('status')->first();
        $next = $stop->round->nextOpenStop();

        return ($next ? redirect()->route('courier.stops.show', $next) : redirect()->route('courier.index'))
            ->with('flash', "{$package->package_number}: {$package->status->name}.");
    }
}
