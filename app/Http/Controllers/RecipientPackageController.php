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
 * De schermen van de ontvanger: zijn pakketten, volgen en datum of adres wijzigen (S-07, S-08, UC-11 en UC-13).
 */
class RecipientPackageController extends Controller
{
    /**
     * De stappen die de ontvanger in de tijdlijn ziet; de tussenliggende statussen laten we weg.
     */
    private const MILESTONES = ['registered_at_sender', 'ready_at_dc', 'handed_to_delivery_courier', 'delivered_to_customer'];

    public function __construct(private PackageService $packages) {}

    /**
     * Alle pakketten voor deze ontvanger: pakketten waarvan het e-mailadres van de ontvanger gelijk is aan het zijne.
     * Gebruikt door: route GET /mijn-pakketten (my-packages.index), view my-packages/index.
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
     * Volgen van één pakket met een tijdlijn van de belangrijkste stappen.
     * Gebruikt door: route GET /mijn-pakketten/{package} (my-packages.show), view my-packages/show.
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
     * Zoekt een pakket op zijn track-and-tracecode. Een vervallen code verwijst naar de laatste code (UC-11 1a).
     *
     * Zo werkt het: de code moet bij een pakket van deze ontvanger horen en nog geldig zijn, anders volgt een melding.
     * Gebruikt door: route POST /mijn-pakketten/code (my-packages.code), het invoerveld op de lijst.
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
     * Het formulier om bezorgdatum en adres te wijzigen (UC-13).
     * Gebruikt door: route GET /mijn-pakketten/{package}/wijzigen (my-packages.edit), view my-packages/edit.
     */
    public function edit(Package $package): View
    {
        Gate::authorize('view', $package);

        return view('my-packages.edit', ['package' => $package->load('status')]);
    }

    /**
     * Slaat de wijziging op via PackageService::updateDelivery en meldt of er iets is veranderd.
     * Gebruikt door: route PUT /mijn-pakketten/{package} (my-packages.update), het formulier van edit().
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
