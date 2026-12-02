<?php

namespace App\Http\Controllers;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Requests\UpdatePackageDetailsRequest;
use App\Models\Package;
use App\Models\Province;
use App\Models\Status;
use App\Models\StorageLocation;
use App\Services\PackageService;
use App\Services\StatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pakketgegevens in het DC: raadplegen door medewerker en coördinator, bewerken alleen door de coördinator (S-13, S-14).
 */
class DcPackageController extends Controller
{
    /**
     * Zoeken op pakketnummer of plek en filteren op provincie en status (UC-21).
     *
     * Zo werkt het: alle pakketten, met per ingevuld zoekveld een extra voorwaarde, 25 per pagina.
     * Gebruikt door: route GET /dc/pakketten (dc.packages.index), view dc/packages/index.
     */
    public function index(Request $request): View
    {
        $packages = Package::query()
            ->with('province', 'status', 'storageLocation')
            ->when($request->string('q')->trim()->toString(), fn ($query, $term) => $query->where(
                fn ($query) => $query->where('package_number', 'like', "%{$term}%")
                    ->orWhereHas('storageLocation', fn ($location) => $location->where('label', 'like', "%{$term}%"))
            ))
            ->when($request->integer('province'), fn ($query, $provinceId) => $query->where('province_id', $provinceId))
            ->when($request->integer('status'), fn ($query, $statusId) => $query->where('status_id', $statusId))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('dc.packages.index', [
            'packages' => $packages,
            'provinces' => Province::orderBy('name')->get(),
            'statuses' => Status::orderBy('sort_order')->get(),
        ]);
    }

    /**
     * Alle gegevens en de statusgeschiedenis van één pakket.
     * Gebruikt door: route GET /dc/pakketten/{package} (dc.packages.show), view dc/packages/show.
     */
    public function show(Package $package): View
    {
        Gate::authorize('view', $package);

        return view('dc.packages.show', [
            'package' => $package->load('status', 'province', 'storageLocation', 'sender', 'statusLogs.status'),
        ]);
    }

    /**
     * Het bewerkformulier voor de DC-coördinator (UC-22), met ook de correctiestappen in de statuskeuze.
     * Gebruikt door: route GET /dc/pakketten/{package}/bewerken (dc.packages.edit), view dc/packages/edit.
     */
    public function edit(Request $request, Package $package, StatusService $statusService): View
    {
        Gate::authorize('update', $package);

        return view('dc.packages.edit', [
            'package' => $package->load('status', 'province', 'storageLocation', 'sender', 'statusLogs.status'),
            'provinces' => Province::orderBy('name')->get(),
            'locations' => StorageLocation::with('package')->orderBy('label')->get()->groupBy('province_id'),
            'statuses' => $statusService->nextStatuses($package, $request->user(), withCorrections: true),
        ]);
    }

    /**
     * Slaat de wijzigingen van de coördinator op via PackageService::updateDetails.
     * Gebruikt door: route PUT /dc/pakketten/{package} (dc.packages.update), het formulier van edit().
     */
    public function update(UpdatePackageDetailsRequest $request, Package $package, PackageService $packageService): RedirectResponse
    {
        Gate::authorize('update', $package);

        try {
            $packageService->updateDetails($package, $request->validated(), $request->user());
        } catch (StatusTransitionNotAllowed $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        return redirect()->route('dc.packages.edit', $package)->with('flash', 'Pakket opgeslagen.');
    }
}
