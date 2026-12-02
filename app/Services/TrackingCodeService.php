<?php

namespace App\Services;

use App\Jobs\SendTrackingCodeMail;
use App\Models\Package;
use App\Models\TrackingCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Een nieuwe track-and-tracecode voor een pakket: de oude vervalt en de ontvanger krijgt de nieuwe per e-mail (UC-14, BR-07).
 *
 * Gebruikt door: PackageService, bij het aanmelden van een pakket en bij elke wijziging door de ontvanger.
 */
class TrackingCodeService
{
    /**
     * Geeft een nieuwe code uit.
     *
     * Zo werkt het: de oude code krijgt een verlooptijd, de nieuwe wordt opgeslagen en de e-mail gaat daarna via de
     * wachtrij (SendTrackingCodeMail) weg.
     * Gebruikt door: PackageService::register en updateDelivery.
     */
    public function issue(Package $package): TrackingCode
    {
        $code = DB::transaction(function () use ($package) {
            $package->trackingCodes()->whereNull('expired_at')->update(['expired_at' => now()]);

            return $package->trackingCodes()->create(['code' => $this->newCode()]);
        });

        // De e-mail gaat via de wachtrij, pas na het opslaan en met nieuwe pogingen als hij mislukt (UC-14 2a)
        SendTrackingCodeMail::dispatch($code)->afterCommit();

        return $code;
    }

    /**
     * Een willekeurige code van 12 hoofdletters en cijfers die nog niet bestaat. Gebruikt door: issue().
     */
    private function newCode(): string
    {
        do {
            $code = Str::upper(Str::random(12));
        } while (TrackingCode::where('code', $code)->exists());

        return $code;
    }
}
