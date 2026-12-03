<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePriceClassRequest;
use App\Models\PriceClass;
use App\Services\PriceClassService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Beheer van de prijstabel (UC-43).
 */
class PriceClassController extends Controller
{
    public function __construct(private PriceClassService $priceClasses) {}

    /**
     * Prijstabel met het aantal pakketten per klasse. Route: GET /beheer/prijsklassen.
     */
    public function index(): View
    {
        return view('admin.price-classes.index', ['priceClasses' => PriceClass::withCount('packages')->orderBy('max_weight_g')->get()]);
    }

    /**
     * Leeg formulier. Route: GET /beheer/prijsklassen/nieuw.
     */
    public function create(): View
    {
        return view('admin.price-classes.form', ['priceClass' => new PriceClass]);
    }

    /**
     * Voegt een klasse toe. Route: POST /beheer/prijsklassen.
     */
    public function store(SavePriceClassRequest $request): RedirectResponse
    {
        $this->priceClasses->save(null, $request->validated());

        return redirect()->route('admin.price-classes.index')->with('flash', 'De prijsklasse is toegevoegd.');
    }

    /**
     * Ingevuld formulier. Route: GET /beheer/prijsklassen/{priceClass}/bewerken.
     */
    public function edit(PriceClass $priceClass): View
    {
        return view('admin.price-classes.form', ['priceClass' => $priceClass]);
    }

    /**
     * Wijzigt een klasse; bestaande pakketten houden hun prijs. Route: PUT /beheer/prijsklassen/{priceClass}.
     */
    public function update(SavePriceClassRequest $request, PriceClass $priceClass): RedirectResponse
    {
        $this->priceClasses->save($priceClass, $request->validated());

        return redirect()->route('admin.price-classes.index')->with('flash', 'De prijsklasse is opgeslagen. Nieuwe aanmeldingen gebruiken de nieuwe prijs.');
    }

    /**
     * Verwijdert een klasse die niet in gebruik is. Route: DELETE /beheer/prijsklassen/{priceClass}.
     */
    public function destroy(PriceClass $priceClass): RedirectResponse
    {
        $this->priceClasses->delete($priceClass);

        return redirect()->route('admin.price-classes.index')->with('flash', 'De prijsklasse is verwijderd.');
    }
}
