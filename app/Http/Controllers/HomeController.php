<?php

namespace App\Http\Controllers;

use App\Http\Requests\PriceQuoteRequest;
use App\Models\PriceClass;
use Illuminate\View\View;

/**
 * De openbare voorpagina met prijstabel en prijscalculator.
 */
class HomeController extends Controller
{
    /**
     * Toont de prijstabel en, na invullen, de prijs voor dat pakket. Route: GET /.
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
