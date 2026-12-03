<?php

namespace App\Http\Controllers;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Requests\TrackingCodeRequest;
use App\Http\Requests\UpdateDeliveryRequest;
use App\Models\Package;
use App\Models\Status;
use App\Models\TrackingCode;
use App\Services\PackageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * De schermen van de ontvanger: overzicht, volgen en wijzigen (UC-11, UC-13).
 */
class RecipientPackageController extends Controller
{
    /**
     * De stappen in de tijdlijn van de ontvanger; tussenstatussen laten we weg.
     */
    private const MILESTONES = ['registered_at_sender', 'ready_at_dc', 'handed_to_delivery_courier', 'delivered_to_customer'];

    public function __construct(private PackageService $packages) {}

    /**
     * Pakketten met het e-mailadres van de ontvanger. Route: GET /mijn-pakketten.
     */
    public function index(Request $request): View
    {
        return view('my-packages.index', [
            'packages' => Package::query()
                ->with('status', 'sender', 'activeTrackingCode')
                ->forRecipient($request->user())
                ->latest('id')
                ->paginate(25),
        ]);
    }

    /**
     * Een pakket volgen met tijdlijn. Route: GET /mijn-pakketten/{package}.
     */
    public function show(Package $package): View
    {
        Gate::authorize('view', $package);

        return view('my-packages.show', [
            'package' => $package->load('status', 'sender', 'activeTrackingCode'),
            'milestones' => Status::whereIn('code', self::MILESTONES)->orderBy('sort_order')->get(),
        ]);
    }

    /**
     * Zoekt op trackcode; die moet van deze ontvanger en nog geldig zijn. Route: POST /mijn-pakketten/code.
     */
    public function trackingCode(TrackingCodeRequest $request): RedirectResponse
    {
        $trackingCode = TrackingCode::query()
            ->where('code', $request->validated('code'))
            ->whereHas('package', fn (Builder $package) => $package->forRecipient($request->user()))
            ->first()
            ?? throw ValidationException::withMessages(['code' => 'Onbekende code.']);

        if (! $trackingCode->isValid()) {
            throw ValidationException::withMessages(['code' => 'Deze code is vervallen. Gebruik de laatste code in uw e-mail.']);
        }

        return redirect()->route('my-packages.show', $trackingCode->package_id);
    }

    /**
     * Formulier voor datum en adres. Route: GET /mijn-pakketten/{package}/wijzigen.
     */
    public function edit(Package $package): View
    {
        Gate::authorize('view', $package);

        return view('my-packages.edit', ['package' => $package->load('status')]);
    }

    /**
     * Slaat de wijziging op. Route: PUT /mijn-pakketten/{package}.
     */
    public function update(UpdateDeliveryRequest $request, Package $package): RedirectResponse
    {
        try {
            $changed = $this->packages->updateDelivery($package, $request->validated(), $request->user());
        } catch (StatusTransitionNotAllowed $exception) {
            throw ValidationException::withMessages(['postcode' => $exception->getMessage()]);
        }

        return redirect()->route('my-packages.show', $package)->with('flash', $changed
            ? 'Uw wijziging is opgeslagen. U krijgt een nieuwe track-and-tracecode per e-mail.'
            : 'Er is niets gewijzigd.');
    }
}
