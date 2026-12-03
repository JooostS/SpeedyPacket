<?php

namespace App\Services;

use App\Jobs\SendTrackingCodeMail;
use App\Models\Package;
use App\Models\TrackingCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Geeft een pakket een nieuwe trackcode; de oude vervalt en de ontvanger krijgt een e-mail (UC-14, BR-07).
 *
 * Gebruikt door: PackageService.
 */
class TrackingCodeService
{
    /**
     * Oude code laten vervallen, nieuwe opslaan, e-mail via de wachtrij.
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
     * Unieke code van 12 hoofdletters en cijfers.
     */
    private function newCode(): string
    {
        do {
            $code = Str::upper(Str::random(12));
        } while (TrackingCode::where('code', $code)->exists());

        return $code;
    }
}
