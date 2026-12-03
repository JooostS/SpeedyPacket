<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Controllers\Controller;
use App\Http\Resources\BillingPackageResource;
use App\Models\Package;
use App\Services\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * De facturatie-API (TO 6.1).
 * Antwoorden: 200 gelukt, 401 token ongeldig, 404 onbekend pakket, 409 al uitgelezen of verkeerde status.
 */
class BillingController extends Controller
{
    public function __construct(private BillingService $billing) {}

    /**
     * Te factureren pakketten. Route: GET /api/v1/facturatie/pakketten.
     */
    public function index(): AnonymousResourceCollection
    {
        return BillingPackageResource::collection($this->billing->pendingPackages());
    }

    /**
     * Meldt een pakket als uitgelezen; een tweede keer geeft 409.
     * Route: POST /api/v1/facturatie/pakketten/{packageNumber}/uitgelezen.
     */
    public function read(Request $request, string $packageNumber): JsonResponse
    {
        $package = $this->packageOr404($packageNumber);

        try {
            $readout = $this->billing->markRead($package, $request->attributes->get('api_client'));
        } catch (StatusTransitionNotAllowed $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['data' => [
            'package_number' => $package->package_number,
            'status' => $package->status->code,
            'read_at' => $readout->read_at->toIso8601String(),
        ]]);
    }

    /**
     * Meldt betaling; het pakket wordt afgerond. Route: POST /api/v1/facturatie/pakketten/{packageNumber}/betaald.
     */
    public function paid(string $packageNumber): JsonResponse
    {
        $package = $this->packageOr404($packageNumber);

        try {
            $readout = $this->billing->markPaid($package);
        } catch (StatusTransitionNotAllowed $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['data' => [
            'package_number' => $package->package_number,
            'status' => $package->status->code,
            'paid_at' => $readout->paid_at->toIso8601String(),
        ]]);
    }

    /**
     * Zoekt het pakket op nummer, anders een 404 als JSON.
     */
    private function packageOr404(string $packageNumber): Package
    {
        return Package::query()->where('package_number', $packageNumber)->first()
            ?? abort(response()->json(['message' => 'Onbekend pakket.'], 404));
    }
}
