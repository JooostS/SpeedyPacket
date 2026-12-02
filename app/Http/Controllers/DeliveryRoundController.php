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
 * De bezorglijst van de koerier met adresdetail, volgorde en locatie (S-15, S-16, S-17, UC-24 t/m UC-26 en UC-33).
 * Het rekenwerk zit in DeliveryRoundService; deze controller koppelt de schermen eraan.
 */
class DeliveryRoundController extends Controller
{
    public function __construct(private DeliveryRoundService $rounds) {}

    /**
     * De bezorglijst van vandaag. Openen start de ronde en zet nieuwe pakketten voor het rayon in de lijst.
     * Gebruikt door: route GET /koerier (courier.index), view courier/index.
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
     * Het adres en de details van één stop. De route zorgt dat een koerier alleen zijn eigen stops kan openen.
     * Gebruikt door: route GET /koerier/stops/{stop} (courier.stops.show), view courier/show.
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
     * Het scherm waar de koerier de volgorde van de open stops aanpast.
     * Gebruikt door: route GET /koerier/volgorde (courier.order), view courier/order.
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
     * Slaat de nieuwe volgorde op. Klopt de lijst niet meer (bijvoorbeeld een stop is net afgerond), dan volgt een melding.
     * Gebruikt door: route PUT /koerier/volgorde (courier.order.update).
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
     * De telefoon geeft zijn positie door zolang de pagina openstaat; na "Ronde afronden" wordt dit genegeerd.
     * Gebruikt door: route POST /koerier/locatie (courier.location), aangeroepen door de JavaScript op de bezorglijst.
     */
    public function updateLocation(UpdateCourierLocationRequest $request): Response
    {
        $this->rounds->updateLocation($this->currentRound($request), $request->float('latitude'), $request->float('longitude'));

        return response()->noContent();
    }

    /**
     * Sluit de ronde van vandaag af en stopt het delen van de locatie.
     * Gebruikt door: route POST /koerier/afronden (courier.finish), knop "Ronde afronden".
     */
    public function finish(Request $request): RedirectResponse
    {
        $this->rounds->finish($this->currentRound($request));

        return redirect()->route('courier.index')->with('flash', 'De ronde is afgerond. Uw locatie wordt niet meer gedeeld.');
    }

    /**
     * Heropent de afgesloten ronde, zodat nieuwe pakketten weer in de lijst komen.
     * Gebruikt door: route POST /koerier/hervatten (courier.resume), knop "Ronde hervatten".
     */
    public function resume(Request $request): RedirectResponse
    {
        $this->rounds->resume($this->currentRound($request));

        return redirect()->route('courier.index')->with('flash', 'De ronde is hervat. Nieuwe pakketten staan weer in uw lijst.');
    }

    /**
     * De ronde van vandaag van de ingelogde koerier; is er geen, dan volgt een 404.
     * Gebruikt door: updateOrder(), updateLocation(), finish() en resume().
     */
    private function currentRound(Request $request): DeliveryRound
    {
        return $this->rounds->findToday($request->user()) ?? abort(404);
    }
}
