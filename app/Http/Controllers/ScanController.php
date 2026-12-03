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
 * Scannen en handmatig invoeren (UC-17, UC-18). Scannen doet ook de koerier bij het ophalen (UC-29).
 */
class ScanController extends Controller
{
    public function __construct(private StatusService $statusService) {}

    /**
     * Scanscherm met het resultaat van de vorige scan. Route: GET /scan.
     */
    public function index(Request $request): View
    {
        return view('scan.index', ['result' => $this->result($request)]);
    }

    /**
     * Voert de volgende stap uit als er precies één mogelijk is, anders een foutmelding. Route: POST /scan.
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
     * Pakket opzoeken en de toegestane statussen tonen. Route: GET /handmatig.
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
     * Zet de gekozen status. Route: POST /handmatig.
     */
    public function storeManual(ManualStatusRequest $request): RedirectResponse
    {
        $package = $this->packageFor($request->validated('code'));

        return $this->record($request, $package, Status::withCode($request->validated('status')), 'manual', route('manual', ['code' => $package->package_number]));
    }

    /**
     * Zoekt het pakket op nummer, QR-token of retourbon-token.
     */
    private function packageFor(string $code): Package
    {
        return Package::findByCode($code)
            ?? throw ValidationException::withMessages(['code' => 'Onbekend pakket.']);
    }

    /**
     * Zet de status en onthoudt het resultaat, zodat het scherm toont waar het pakket heen moet.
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
     * Het resultaat van de vorige scan, met rayon en opslagplek.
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
