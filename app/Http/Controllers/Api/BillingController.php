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
 * De facturatie-API (TO 6.1): pakketten ophalen, als uitgelezen en als betaald melden.
 * Antwoorden: 200 gelukt, 401 token ongeldig, 404 onbekend pakket, 409 al uitgelezen of verkeerde status.
 */
class BillingController extends Controller
{
    public function __construct(private BillingService $billing) {}

    /**
     * De afgeleverde pakketten die facturatie nog moet uitlezen.
     * Gebruikt door: het facturatiesysteem, route GET /api/v1/facturatie/pakketten (billing.index, zie routes/api.php).
     */
    public function index(): AnonymousResourceCollection
    {
        return BillingPackageResource::collection($this->billing->pendingPackages());
    }

    /**
     * Facturatie meldt dat het pakket is uitgelezen. Een tweede keer geeft een 409.
     * Gebruikt door: het facturatiesysteem, route POST /api/v1/facturatie/pakketten/{packageNumber}/uitgelezen (billing.read).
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
     * Facturatie meldt dat de factuur is betaald; het pakket wordt dan afgerond.
     * Gebruikt door: het facturatiesysteem, route POST /api/v1/facturatie/pakketten/{packageNumber}/betaald (billing.paid).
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
     * Zoekt het pakket op nummer, of geeft een JSON-antwoord met status 404. Gebruikt door: read() en paid().
     */
    private function packageOr404(string $packageNumber): Package
    {
        return Package::query()->where('package_number', $packageNumber)->first()
            ?? abort(response()->json(['message' => 'Onbekend pakket.'], 404));
    }
}
