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
 * Retour aanmelden en de retourbon (UC-15, UC-16).
 */
class PackageReturnController extends Controller
{
    public function __construct(private PackageReturnService $returns) {}

    /**
     * Formulier met de uiterste retourdatum. Route: GET /mijn-pakketten/{package}/retour.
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
     * Meldt de retour aan en toont de bon. Route: POST /mijn-pakketten/{package}/retour.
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
     * De retourbon met QR-code. Route: GET /mijn-pakketten/{package}/retourbon.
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
