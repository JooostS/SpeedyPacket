<?php

namespace App\Http\Controllers;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Requests\StorePackageReturnRequest;
use App\Models\Package;
use App\Models\PackageReturn;
use App\Services\PackageReturnService;
use App\Services\QrService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Een retour aanmelden en de retourbon tonen (S-09, S-10, UC-15 en UC-16).
 */
class PackageReturnController extends Controller
{
    public function __construct(private PackageReturnService $returns) {}

    /**
     * Het formulier "Retour aanmelden" met de uiterste retourdatum.
     * Gebruikt door: route GET /mijn-pakketten/{package}/retour (my-packages.return), view my-packages/return.
     */
    public function create(Package $package): View
    {
        Gate::authorize('view', $package);

        return view('my-packages.return', [
            'package' => $package->load('status', 'packageReturn'),
            'deadline' => $package->returnDeadline(),
        ]);
    }

    /**
     * Meldt de retour aan via PackageReturnService::create en stuurt door naar de retourbon.
     * Gebruikt door: route POST /mijn-pakketten/{package}/retour (my-packages.return.store).
     */
    public function store(StorePackageReturnRequest $request, Package $package): RedirectResponse
    {
        try {
            $this->returns->create($package, $request->user(), $request->validated('reason'), $request->validated('remarks'));
        } catch (StatusTransitionNotAllowed $exception) {
            throw ValidationException::withMessages(['reason' => $exception->getMessage()]);
        }

        return redirect()->route('my-packages.return-slip', $package)
            ->with('flash', 'De retour is aangemeld. Print de retourbon en plak hem op het pakket.');
    }

    /**
     * De retourbon: retouradres van de verzender, ontvanger, pakketnummer, QR-code en uiterste retourdatum (UC-15 stap 4).
     * Gebruikt door: route GET /mijn-pakketten/{package}/retourbon (my-packages.return-slip), view my-packages/return-slip.
     */
    public function show(Package $package, QrService $qr): View
    {
        Gate::authorize('view', $package);

        $return = $package->packageReturn ?? abort(404);

        return view('my-packages.return-slip', [
            'package' => $package->load('sender'),
            'return' => $return,
            // alleen de token van deze retour (BR-01); het DC scant hiermee de retour binnen
            'qrCode' => $qr->dataUri($return->qr_token),
            'deliveredAt' => $return->return_deadline->copy()->subDays(PackageReturn::TERM_DAYS),
        ]);
    }
}
