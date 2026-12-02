<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePriceClassRequest;
use App\Models\PriceClass;
use App\Services\PriceClassService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * De prijstabel beheren (UC-43), met hetzelfde lijst-en-formulierpatroon als het gebruikersbeheer.
 */
class PriceClassController extends Controller
{
    public function __construct(private PriceClassService $priceClasses) {}

    /**
     * De prijstabel met het aantal pakketten per klasse. Gebruikt door: route GET /beheer/prijsklassen.
     */
    public function index(): View
    {
        return view('admin.price-classes.index', ['priceClasses' => PriceClass::withCount('packages')->orderBy('max_weight_g')->get()]);
    }

    /**
     * Leeg formulier voor een nieuwe klasse. Gebruikt door: route GET /beheer/prijsklassen/nieuw.
     */
    public function create(): View
    {
        return view('admin.price-classes.form', ['priceClass' => new PriceClass]);
    }

    /**
     * Voegt de klasse toe via PriceClassService::save. Gebruikt door: route POST /beheer/prijsklassen.
     */
    public function store(SavePriceClassRequest $request): RedirectResponse
    {
        $this->priceClasses->save(null, $request->validated());

        return redirect()->route('admin.price-classes.index')->with('flash', 'De prijsklasse is toegevoegd.');
    }

    /**
     * Hetzelfde formulier, ingevuld met een bestaande klasse. Gebruikt door: route GET /beheer/prijsklassen/{priceClass}/bewerken.
     */
    public function edit(PriceClass $priceClass): View
    {
        return view('admin.price-classes.form', ['priceClass' => $priceClass]);
    }

    /**
     * Wijzigt de klasse via PriceClassService::save. Bestaande pakketten houden hun oude prijs.
     * Gebruikt door: route PUT /beheer/prijsklassen/{priceClass}.
     */
    public function update(SavePriceClassRequest $request, PriceClass $priceClass): RedirectResponse
    {
        $this->priceClasses->save($priceClass, $request->validated());

        return redirect()->route('admin.price-classes.index')->with('flash', 'De prijsklasse is opgeslagen. Nieuwe aanmeldingen gebruiken de nieuwe prijs.');
    }

    /**
     * Verwijdert de klasse via PriceClassService::delete, tenzij er pakketten aan hangen.
     * Gebruikt door: route DELETE /beheer/prijsklassen/{priceClass}.
     */
    public function destroy(PriceClass $priceClass): RedirectResponse
    {
        $this->priceClasses->delete($priceClass);

        return redirect()->route('admin.price-classes.index')->with('flash', 'De prijsklasse is verwijderd.');
    }
}
