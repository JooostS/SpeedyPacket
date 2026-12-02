<?php

namespace App\Services;

use App\Exceptions\StatusTransitionNotAllowed;
use App\Models\Package;
use App\Models\PackageReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Een retour aanmelden (UC-15 en UC-16): de termijn van 30 dagen controleren, de kosten vastleggen
 * en de status op "Retour aangemeld" zetten.
 *
 * Gebruikt door: PackageReturnController (de schermen "Retour aanmelden" en "Retourbon" van de ontvanger).
 */
class PackageReturnService
{
    public function __construct(private StatusService $statusService) {}

    /**
     * Meldt een retour aan voor een afgeleverd pakket.
     *
     * Zo werkt het: (1) pakket vergrendelen, (2) er mag nog geen retour zijn, (3) het pakket moet afgeleverd zijn en de
     * termijn van 30 dagen mag niet voorbij zijn, (4) de retour opslaan met een eigen QR-token voor de retourbon en de
     * kosten (bij "niet gewild" voor de klant), (5) de status op "Retour aangemeld" zetten.
     * Gebruikt door: PackageReturnController::store.
     *
     * @throws ValidationException als er al een retour is, het pakket niet is afgeleverd of de termijn voorbij is
     * @throws StatusTransitionNotAllowed als de statusovergang niet mag
     */
    public function create(Package $package, User $recipient, string $reason, ?string $remarks): PackageReturn
    {
        return DB::transaction(function () use ($package, $recipient, $reason, $remarks) {
            // vergrendeld, zodat twee gelijktijdige aanvragen niet allebei een retour maken
            $package = Package::query()->with('status')->lockForUpdate()->findOrFail($package->id);

            if ($package->packageReturn()->exists()) {
                throw ValidationException::withMessages(['reason' => 'Voor dit pakket is al een retour aangemeld.']);
            }

            $deadline = $package->returnDeadline()
                ?? throw ValidationException::withMessages(['reason' => 'Retour is pas mogelijk nadat het pakket is afgeleverd.']);

            if ($deadline->copy()->endOfDay()->isPast()) {
                throw ValidationException::withMessages(['reason' => 'De retourtermijn van '.PackageReturn::TERM_DAYS.' dagen is verlopen.']);
            }

            // UC-16: afgeleverd maar niet gewild is voor rekening van de klant; bij een andere reden is de
            // kostendrager niet bepaald. Het bedrag is het voorstel uit het TO: de prijs van de heenreis.
            $customerPays = $reason === 'not_wanted';

            $return = $package->packageReturn()->create([
                'reported_by_id' => $recipient->id,
                'qr_token' => $this->newQrToken(),
                'reason' => $reason,
                'remarks' => $remarks,
                'cost_bearer' => $customerPays ? 'customer' : 'to_be_determined',
                'amount' => $customerPays ? $package->price : null,
                'return_deadline' => $deadline->toDateString(),
            ]);

            $this->statusService->set($package, 'return_registered', $recipient, 'manual');

            return $return;
        });
    }

    /**
     * Een unieke token voor de QR-code op de retourbon, zodat het DC de retour kan scannen.
     * Gebruikt door: create().
     */
    private function newQrToken(): string
    {
        do {
            $token = Str::random(32);
        } while (PackageReturn::where('qr_token', $token)->exists());

        return $token;
    }
}
