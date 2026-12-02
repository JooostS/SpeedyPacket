<?php

namespace App\Http\Controllers;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Requests\ManualStatusRequest;
use App\Http\Requests\ScanPackageRequest;
use App\Models\Package;
use App\Models\Role;
use App\Models\Status;
use App\Services\StatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pakketten scannen en handmatig invoeren in het DC (S-11, S-12, UC-17 en UC-18).
 * Het scherm met de camera is ook voor de koerier, voor het ophalen bij de verzender (UC-29).
 */
class ScanController extends Controller
{
    public function __construct(private StatusService $statusService) {}

    /**
     * Het scanscherm met de camera, plus het resultaat van de vorige scan.
     * Gebruikt door: route GET /scan (scan), view scan/index (met qr-camera.js).
     */
    public function index(Request $request): View
    {
        return view('scan.index', ['result' => $this->result($request)]);
    }

    /**
     * Het systeem bepaalt zelf de volgende stap uit het statusdiagram (UC-17 stap 3).
     *
     * Zo werkt het: zoekt het pakket bij de gescande code, vraagt de toegestane vervolgstappen op en voert de stap uit
     * als er precies één mogelijk is. Zijn er meer of geen, dan volgt een foutmelding en verandert er niets.
     * Gebruikt door: route POST /scan (scan.store), na een gelezen QR-code.
     */
    public function scan(ScanPackageRequest $request): RedirectResponse
    {
        $package = $this->packageFor($request->validated('code'));
        $next = $this->statusService->nextStatuses($package, $request->user());

        if ($next->count() !== 1) {
            // De koerier levert af bij het adres in de bezorglijst en heeft geen handmatig scherm
            $multiple = $request->user()->hasRole(Role::COURIER)
                ? 'Dit pakket scant u bij het adres in uw bezorglijst. Er is niets gewijzigd.'
                : 'Er zijn meerdere vervolgstappen mogelijk. Gebruik handmatig invoeren.';

            throw ValidationException::withMessages(['code' => $next->isEmpty()
                ? "Geen vervolgstap voor u: het pakket heeft de status \"{$package->status->name}\". Dit kan een dubbele scan zijn, of een andere rol is nu aan de beurt (bijvoorbeeld de koerier bij het ophalen). Er is niets gewijzigd."
                : $multiple]);
        }

        return $this->record($request, $package, $next->first(), 'scan', route('scan'));
    }

    /**
     * Zoekt het pakket op ter controle en biedt de toegestane statussen aan (UC-18 stap 2 en 3).
     * Gebruikt door: route GET /handmatig (manual), view scan/manual; alleen de DC-medewerker en -coördinator.
     */
    public function manual(Request $request): View
    {
        $code = ScanPackageRequest::normalize($request->string('code')->toString());
        $package = preg_match(ScanPackageRequest::CODE_FORMAT, $code) ? Package::findByCode($code) : null;

        return view('scan.manual', [
            'searched' => $request->filled('code'),
            'package' => $package?->load('status', 'province', 'storageLocation', 'sender'),
            'nextStatuses' => $package ? $this->statusService->nextStatuses($package, $request->user()) : collect(),
            'result' => $this->result($request),
        ]);
    }

    /**
     * Zet het pakket op de status die de medewerker koos.
     * Gebruikt door: route POST /handmatig (manual.store), het formulier van manual().
     */
    public function storeManual(ManualStatusRequest $request): RedirectResponse
    {
        $package = $this->packageFor($request->validated('code'));

        return $this->record($request, $package, Status::withCode($request->validated('status')), 'manual', route('manual', ['code' => $package->package_number]));
    }

    /**
     * Zoekt het pakket bij een pakketnummer, QR-token of retourbon-token; een onbekende code geeft een foutmelding.
     * Gebruikt door: scan() en storeManual().
     */
    private function packageFor(string $code): Package
    {
        return Package::findByCode($code)
            ?? throw ValidationException::withMessages(['code' => 'Onbekend pakket.']);
    }

    /**
     * Voert de statuswijziging uit en onthoudt het resultaat in de sessie, zodat het scherm daarna kan tonen waar het
     * pakket neergezet moet worden. Gebruikt door: scan() en storeManual().
     */
    private function record(Request $request, Package $package, Status $to, string $method, string $redirectTo): RedirectResponse
    {
        $from = $package->status;

        try {
            $this->statusService->set($package, $to, $request->user(), $method);
        } catch (StatusTransitionNotAllowed $exception) {
            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        return redirect($redirectTo)->with('scanned', ['package' => $package->id, 'from' => $from->name, 'to' => $to->name]);
    }

    /**
     * Het resultaat van de vorige scan, met rayon en opslagplek om het pakket neer te zetten.
     *
     * @return array{package: Package, from: string, to: string}|null
     */
    private function result(Request $request): ?array
    {
        $scanned = $request->session()->get('scanned');
        $package = $scanned ? Package::with('province', 'storageLocation')->find($scanned['package']) : null;

        return $package ? ['package' => $package, 'from' => $scanned['from'], 'to' => $scanned['to']] : null;
    }
}
