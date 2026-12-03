<?php

namespace App\Http\Controllers;

use App\Exceptions\DeliveryRoundException;
use App\Http\Requests\UpdateCourierLocationRequest;
use App\Http\Requests\UpdateStopOrderRequest;
use App\Models\DeliveryRound;
use App\Models\DeliveryStop;
use App\Models\TrafficReport;
use App\Services\DeliveryRoundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Bezorglijst, adresdetail, volgorde en locatie van de koerier. De logica zit in DeliveryRoundService.
 */
class DeliveryRoundController extends Controller
{
    public function __construct(private DeliveryRoundService $rounds) {}

    /**
     * Bezorglijst van vandaag; openen start de ronde. Route: GET /koerier.
     */
    public function index(Request $request): View
    {
        $round = $this->rounds->todayFor($request->user());
        $province = $request->user()->province;

        return view('courier.index', [
            'round' => $round,
            'stops' => $round->stops()->with('package.status')->get(),
            // verkeershinder in het rayon, bovenaan de lijst (UC-24 stap 3)
            'reports' => $province ? TrafficReport::currentFor($province) : collect(),
        ]);
    }

    /**
     * Details van een stop; alleen eigen stops. Route: GET /koerier/stops/{stop}.
     */
    public function show(DeliveryStop $stop): View
    {
        $stop->load('package.status', 'round');
        $stops = $stop->round->stops()->pluck('id');

        return view('courier.show', [
            'stop' => $stop,
            'number' => $stops->search($stop->id) + 1,
            'total' => $stops->count(),
        ]);
    }

    /**
     * Scherm om de volgorde aan te passen. Route: GET /koerier/volgorde.
     */
    public function order(Request $request): View
    {
        $round = $this->rounds->todayFor($request->user());

        return view('courier.order', [
            'round' => $round,
            'stops' => $round->stops()->whereNull('completed_at')->with('package')->get(),
        ]);
    }

    /**
     * Slaat de volgorde op. Route: PUT /koerier/volgorde.
     */
    public function updateOrder(UpdateStopOrderRequest $request): RedirectResponse
    {
        try {
            $this->rounds->reorder($this->currentRound($request), array_map(intval(...), $request->validated('stops')));
        } catch (DeliveryRoundException $exception) {
            throw ValidationException::withMessages(['stops' => $exception->getMessage()]);
        }

        return redirect()->route('courier.index')->with('flash', 'De volgorde is opgeslagen.');
    }

    /**
     * Ontvangt de positie van de telefoon (courier-location.js). Route: POST /koerier/locatie.
     */
    public function updateLocation(UpdateCourierLocationRequest $request): Response
    {
        $this->rounds->updateLocation($this->currentRound($request), $request->float('latitude'), $request->float('longitude'));

        return response()->noContent();
    }

    /**
     * Rondt de ronde af en stopt het delen van de locatie. Route: POST /koerier/afronden.
     */
    public function finish(Request $request): RedirectResponse
    {
        $this->rounds->finish($this->currentRound($request));

        return redirect()->route('courier.index')->with('flash', 'De ronde is afgerond. Uw locatie wordt niet meer gedeeld.');
    }

    /**
     * Heropent de ronde. Route: POST /koerier/hervatten.
     */
    public function resume(Request $request): RedirectResponse
    {
        $this->rounds->resume($this->currentRound($request));

        return redirect()->route('courier.index')->with('flash', 'De ronde is hervat. Nieuwe pakketten staan weer in uw lijst.');
    }

    /**
     * De ronde van vandaag, anders een 404.
     */
    private function currentRound(Request $request): DeliveryRound
    {
        return $this->rounds->findToday($request->user()) ?? abort(404);
    }
}
