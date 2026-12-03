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
 * Een retour aanmelden (UC-15, UC-16).
 *
 * Gebruikt door: PackageReturnController.
 */
class PackageReturnService
{
    public function __construct(private StatusService $statusService) {}

    /**
     * Stappen: pakket vergrendelen → nog geen retour? → afgeleverd en binnen 30 dagen? →
     * retour opslaan met eigen QR-token en kosten → status "Retour aangemeld".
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
     * Unieke token voor de QR-code op de retourbon, zodat het DC de retour kan scannen.
     */
    private function newQrToken(): string
    {
        do {
            $token = Str::random(32);
        } while (PackageReturn::where('qr_token', $token)->exists());

        return $token;
    }
}
