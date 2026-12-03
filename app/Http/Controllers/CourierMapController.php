<?php

namespace App\Http\Controllers;

use App\Models\DeliveryStop;
use App\Services\DeliveryRoundService;
use App\Services\GeocodingService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * De kaart van de koerier met de stops van vandaag.
 */
class CourierMapController extends Controller
{
    /**
     * Stappen: stops ophalen → adressen zonder plek opzoeken (GeocodingService) → stops met een plek op de kaart,
     * de rest in de lijst eronder. Route: GET /koerier/kaart.
     */
    public function __invoke(Request $request, DeliveryRoundService $rounds, GeocodingService $geocoding): View
    {
        $round = $rounds->todayFor($request->user());
        $stops = $round->stops()->with('package')->get();

        $geocoding->locate($stops->pluck('package'));

        return view('courier.map', [
            'round' => $round,
            'stops' => $stops,
            // Alleen de stops met een plek gaan naar de kaart; de rest staat in een lijst eronder
            'mapStops' => $stops
                ->map(function (DeliveryStop $stop, int $index) {
                    $package = $stop->package;

                    // het nummer is de plek in de hele ronde, ook als eerdere stops geen plek hebben
                    return $package->hasLocation() ? [
                        'id' => $stop->id,
                        'number' => $index + 1,
                        'address' => "{$package->delivery_street} {$package->delivery_house_number}",
                        'postcode' => $package->formattedPostcode(),
                        'city' => $package->delivery_city,
                        'name' => $package->recipient_name,
                        'lat' => (float) $package->latitude,
                        'lng' => (float) $package->longitude,
                        'done' => $stop->isCompleted(),
                        'url' => route('courier.stops.show', $stop),
                    ] : null;
                })
                ->filter()
                ->values(),
        ]);
    }
}
