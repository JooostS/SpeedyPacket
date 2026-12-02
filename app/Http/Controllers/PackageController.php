<?php

namespace App\Http\Controllers;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Requests\StorePackagesRequest;
use App\Http\Requests\UpdatePackageStatusRequest;
use App\Models\Package;
use App\Models\PriceClass;
use App\Models\Status;
use App\Services\PackageService;
use App\Services\QrService;
use App\Services\StatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * De schermen van de verzender: mijn pakketten, aanmelden, details en labels (S-04 t/m S-06).
 */
class PackageController extends Controller
{
    /**
     * Alleen de eigen pakketten, met zoeken op nummer of ontvanger en filteren op status en bezorgdatum (UC-10).
     *
     * Zo werkt het: begint met de pakketten van de ingelogde verzender; elk ingevuld zoekveld voegt een voorwaarde
     * toe (when). Het resultaat staat per 25 op een pagina.
     * Gebruikt door: route GET /pakketten (packages.index), view packages/index.
     */
    public function index(Request $request): View
    {
        $packages = Package::query()
            ->with('status')
            ->whereBelongsTo($request->user(), 'sender')
            ->when($request->string('q')->trim()->toString(), fn ($query, $term) => $query->where(
                fn ($query) => $query->where('package_number', 'like', "%{$term}%")->orWhere('recipient_name', 'like', "%{$term}%")
            ))
            ->when($request->integer('status'), fn ($query, $statusId) => $query->where('status_id', $statusId))
            ->when($request->string('date')->toString(), fn ($query, $period) => match ($period) {
                'today' => $query->whereDate('delivery_date', today()),
                'week' => $query->whereBetween('delivery_date', [now()->startOfWeek(), now()->endOfWeek()]),
                default => $query,
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('packages.index', [
            'packages' => $packages,
            'statuses' => Status::orderBy('sort_order')->get(),
        ]);
    }

    /**
     * Het formulier om één of meer pakketten aan te melden (UC-04).
     * Gebruikt door: route GET /pakketten/aanmelden (packages.create), view packages/create.
     */
    public function create(): View
    {
        // de prijstabel gaat mee naar de pagina, zodat de prijs tijdens het typen verschijnt
        return view('packages.create', [
            'priceClasses' => PriceClass::orderBy('price')->get(['max_weight_g', 'max_dimension_cm', 'price']),
        ]);
    }

    /**
     * Slaat de aangemelde pakketten op en stuurt door naar hun labels.
     *
     * Zo werkt het: StorePackagesRequest controleert de invoer, PackageService maakt de pakketten.
     * Gebruikt door: route POST /pakketten (packages.store), het formulier van create().
     */
    public function store(StorePackagesRequest $request, PackageService $packageService): RedirectResponse
    {
        $packages = $packageService->registerMany($request->user(), $request->validated('packages'));

        return redirect()->route('packages.labels', ['pakketten' => $packages->pluck('id')->all()]);
    }

    /**
     * Details en statusgeschiedenis van één pakket.
     *
     * Zo werkt het: de PackagePolicy (view) laat alleen de verzender van het pakket erbij; de knoppen voor de volgende
     * status komen uit StatusService::nextStatuses.
     * Gebruikt door: route GET /pakketten/{package} (packages.show), view packages/show.
     */
    public function show(Request $request, Package $package, StatusService $statusService): View
    {
        Gate::authorize('view', $package);

        return view('packages.show', [
            'package' => $package->load('status', 'priceClass', 'statusLogs.status'),
            'nextStatuses' => $statusService->nextStatuses($package, $request->user()),
        ]);
    }

    /**
     * De verzender zet zijn pakket op de volgende voorbereidingsstatus (UC-09).
     *
     * Zo werkt het: StatusService::set controleert of de overgang mag; zo niet, dan toont het formulier de foutmelding.
     * Gebruikt door: route POST /pakketten/{package}/status (packages.status), de knop op de detailpagina.
     */
    public function updateStatus(UpdatePackageStatusRequest $request, Package $package, StatusService $statusService): RedirectResponse
    {
        Gate::authorize('view', $package);

        try {
            $statusService->set($package, $request->validated('status'), $request->user(), 'manual');
        } catch (StatusTransitionNotAllowed $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        return redirect()->route('packages.show', $package)->with('flash', "Status bijgewerkt naar \"{$package->status->name}\".");
    }

    /**
     * Labels van de opgegeven pakketten (?pakketten[]=1), of van alle pakketten die nog niet zijn opgehaald.
     *
     * Zo werkt het: zoekt de eigen pakketten en laat QrService per pakket een QR-code met alleen het token tekenen.
     * Gebruikt door: route GET /labels (packages.labels), direct na het aanmelden en via het menu.
     */
    public function labels(Request $request, QrService $qr): View
    {
        $ids = array_filter(array_map('intval', Arr::wrap($request->query('pakketten'))));

        $packages = Package::query()
            ->whereBelongsTo($request->user(), 'sender')
            ->when(
                $ids,
                fn ($query) => $query->whereKey($ids),
                fn ($query) => $query
                    ->whereRelation('status', 'phase', 'sender')
                    ->whereRelation('status', 'code', '!=', 'picked_up_at_sender'),
            )
            ->latest('id')
            ->get();

        return view('packages.labels', [
            'packages' => $packages,
            'sender' => $request->user(),
            // per pakket de QR-code met alleen zijn token (BR-01)
            'qrCodes' => $packages->mapWithKeys(fn (Package $package) => [$package->id => $qr->dataUri($package->qr_token)]),
        ]);
    }
}
