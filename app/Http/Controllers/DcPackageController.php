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
 * Pakketten in het DC: medewerker en coördinator bekijken, alleen de coördinator bewerkt.
 */
class DcPackageController extends Controller
{
    /**
     * Zoeken op nummer of opslagplek, filteren op provincie, plek en status (UC-21). Route: GET /dc/pakketten.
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
            ->when($request->integer('location'), fn ($query, $locationId) => $query->where('storage_location_id', $locationId))
            ->when($request->integer('status'), fn ($query, $statusId) => $query->where('status_id', $statusId))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('dc.packages.index', [
            'packages' => $packages,
            'provinces' => Province::orderBy('name')->get(),
            'locations' => StorageLocation::orderBy('label')->get(),
            'statuses' => Status::orderBy('sort_order')->get(),
        ]);
    }

    /**
     * Gegevens en statusgeschiedenis van een pakket. Route: GET /dc/pakketten/{package}.
     */
    public function show(Package $package): View
    {
        Gate::authorize('view', $package);

        return view('dc.packages.show', [
            'package' => $package->load('status', 'province', 'storageLocation', 'sender', 'statusLogs.status'),
        ]);
    }

    /**
     * Bewerkformulier, met ook de correctiestappen (UC-22). Route: GET /dc/pakketten/{package}/bewerken.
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
     * Slaat de wijzigingen op via PackageService. Route: PUT /dc/pakketten/{package}.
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
