<?php

namespace App\Http\Controllers;

use App\Http\Requests\PriceQuoteRequest;
use App\Models\PriceClass;
use Illuminate\View\View;

/**
 * De startpagina voor het inloggen, met de openbare prijstabel en een prijscalculator.
 */
class HomeController extends Controller
{
    /**
     * Toont de openbare voorpagina met de prijstabel en, als het formulier is ingevuld, de prijs voor dat pakket.
     * Zo werkt het: PriceClass::forPackage zoekt de goedkoopste klasse waar het gewicht en de lengte in passen.
     * Gebruikt door: route GET / (home), view welcome.
     */
    public function __invoke(PriceQuoteRequest $request): View
    {
        $priceClasses = PriceClass::orderBy('max_weight_g')->get();
        $quote = null;

        if ($request->filled('weight_kg')) {
            $weightInGrams = (int) round($request->float('weight_kg') * 1000);

            $quote = [
                'class' => PriceClass::forPackage($weightInGrams, $request->integer('longest_cm')),
                'largest' => $priceClasses->last(),
            ];
        }

        return view('welcome', ['priceClasses' => $priceClasses, 'quote' => $quote]);
    }
}
