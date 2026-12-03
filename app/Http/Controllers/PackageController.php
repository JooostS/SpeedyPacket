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
 * De schermen van de verzender: overzicht, aanmelden, details en labels.
 */
class PackageController extends Controller
{
    /**
     * Eigen pakketten, met zoeken en filteren (UC-10). Route: GET /pakketten.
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
     * Formulier om een of meer pakketten aan te melden. Route: GET /pakketten/aanmelden.
     */
    public function create(): View
    {
        // de prijstabel gaat mee naar de pagina, zodat de prijs tijdens het typen verschijnt
        return view('packages.create', [
            'priceClasses' => PriceClass::orderBy('price')->get(['max_weight_g', 'max_dimension_cm', 'price']),
        ]);
    }

    /**
     * Meldt de pakketten aan en toont de labels. Route: POST /pakketten.
     */
    public function store(StorePackagesRequest $request, PackageService $packageService): RedirectResponse
    {
        $packages = $packageService->registerMany($request->user(), $request->validated('packages'));

        return redirect()->route('packages.labels', ['pakketten' => $packages->pluck('id')->all()]);
    }

    /**
     * Details en geschiedenis; de policy controleert de toegang. Route: GET /pakketten/{package}.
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
     * Volgende voorbereidingsstatus (UC-09). Route: POST /pakketten/{package}/status.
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
     * Labels met QR-code: van de gekozen pakketten, of van alles wat nog niet is opgehaald. Route: GET /labels.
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
