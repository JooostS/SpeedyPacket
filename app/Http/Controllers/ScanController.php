<?php

namespace App\Http\Controllers;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Http\Requests\ScanPackageRequest;
use App\Models\Package;
use App\Models\Role;
use App\Models\Status;
use App\Models\User;
use App\Services\StatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Scannen en handmatig invoeren op één scherm (UC-17, UC-18). Scannen doet ook de koerier bij het ophalen (UC-29).
 */
class ScanController extends Controller
{
    public function __construct(private StatusService $statusService) {}

    /**
     * Scanscherm: het opgezochte pakket met de mogelijke stappen, of het resultaat van de vorige. Route: GET /scan.
     */
    public function index(Request $request): View
    {
        $code = ScanPackageRequest::normalize($request->string('code')->toString());
        $package = preg_match(ScanPackageRequest::CODE_FORMAT, $code) ? Package::findByCode($code) : null;

        return view('scan.index', [
            'result' => $this->result($request),
            'code' => $code,
            'package' => $package?->load('status', 'province', 'storageLocation', 'sender'),
            'nextStatuses' => $package ? $this->choices($package, $request->user()) : collect(),
        ]);
    }

    /**
     * Een scan of getypt nummer toont alleen het pakket; pas met een knop (die de status meestuurt) wordt de
     * stap vastgelegd. Route: POST /scan.
     */
    public function scan(ScanPackageRequest $request): RedirectResponse
    {
        $code = $request->validated('code');
        $package = $this->packageFor($code);
        $choices = $this->choices($package, $request->user());
        // de code blijft in de URL, zodat bij het vastleggen bekend is of er gescand of getypt is
        $page = route('scan', ['code' => $code]);

        if ($choices->isEmpty()) {
            $message = $this->statusService->nextStatuses($package, $request->user())->isEmpty()
                ? "Geen vervolgstap voor u: het pakket heeft de status \"{$package->status->name}\". Dit kan een dubbele scan zijn, of een andere rol is nu aan de beurt (bijvoorbeeld de koerier bij het ophalen). Er is niets gewijzigd."
                : 'Dit pakket scant u bij het adres in uw bezorglijst. Er is niets gewijzigd.';

            throw ValidationException::withMessages(['code' => $message])->redirectTo($page);
        }

        if (! $request->filled('status')) {
            return redirect($page);
        }

        // Dubbele klik of verouderd scherm: alleen een stap die nu nog mag
        $to = $choices->firstWhere('code', $request->input('status'))
            ?? throw ValidationException::withMessages(['code' => 'Deze stap is niet (meer) mogelijk. Er is niets gewijzigd.'])->redirectTo($page);

        // een pakketnummer is overgetypt van het label, een token komt uit de QR-code (BR-08)
        return $this->record($request, $package, $to, str_starts_with($code, 'SP-') ? 'manual' : 'scan');
    }

    /**
     * De stappen waaruit op dit scherm gekozen kan worden. De koerier levert bij meerdere mogelijkheden af bij het
     * adres in de bezorglijst en krijgt hier dus niets te kiezen.
     *
     * @return Collection<int, Status>
     */
    private function choices(Package $package, User $user): Collection
    {
        $next = $this->statusService->nextStatuses($package, $user);

        return $user->hasRole(Role::COURIER) && $next->count() > 1 ? collect() : $next;
    }

    /**
     * Zoekt het pakket op nummer, QR-token of retourbon-token.
     */
    private function packageFor(string $code): Package
    {
        return Package::findByCode($code)
            ?? throw ValidationException::withMessages(['code' => 'Onbekend pakket.'])->redirectTo(route('scan'));
    }

    /**
     * Zet de status en onthoudt het resultaat, zodat het scherm toont waar het pakket heen moet.
     */
    private function record(Request $request, Package $package, Status $to, string $method): RedirectResponse
    {
        $from = $package->status;

        try {
            $this->statusService->set($package, $to, $request->user(), $method);
        } catch (StatusTransitionNotAllowed $exception) {
            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        return redirect()->route('scan')->with('scanned', ['package' => $package->id, 'from' => $from->name, 'to' => $to->name]);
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
