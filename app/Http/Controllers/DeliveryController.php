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
 * Afleveren of "niet thuis" bij een stop (UC-30, UC-31).
 */
class DeliveryController extends Controller
{
    public function __construct(private DeliveryRoundService $rounds) {}

    /**
     * Scherm om de QR-code te scannen. Route: GET /koerier/stops/{stop}/afleveren.
     */
    public function create(DeliveryStop $stop): View
    {
        return view('courier.deliver', ['stop' => $stop->load('package', 'round')]);
    }

    /**
     * Afgeleverd bij de klant. Route: POST /koerier/stops/{stop}/afleveren.
     */
    public function store(ScanPackageRequest $request, DeliveryStop $stop): RedirectResponse
    {
        return $this->complete($request, $stop, 'delivered_to_customer');
    }

    /**
     * Keuze tussen buren of terug naar het verzamelpunt. Route: GET /koerier/stops/{stop}/niet-thuis.
     */
    public function notHome(DeliveryStop $stop): View
    {
        return view('courier.not-home', ['stop' => $stop->load('package', 'round')]);
    }

    /**
     * Verwerkt die keuze. Route: POST /koerier/stops/{stop}/niet-thuis.
     */
    public function storeNotHome(NotHomeRequest $request, DeliveryStop $stop): RedirectResponse
    {
        $status = $request->validated('choice') === 'neighbours' ? 'delivered_to_neighbours' : 'not_home_back_to_collection_point';

        return $this->complete($request, $stop, $status);
    }

    /**
     * Rondt de stop af en gaat naar de volgende open stop, of terug naar de lijst.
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
