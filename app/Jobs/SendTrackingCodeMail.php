<?php

namespace App\Jobs;

use App\Mail\TrackingCodeMail;
use App\Models\TrackingCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Verstuurt de track-and-tracecode en legt het verzendtijdstip vast (UC-14 stap 2 en 3).
 * Het is een wachtrijtaak: de pagina wacht niet op de e-mail en bij een fout probeert Laravel het opnieuw.
 *
 * Gebruikt door: TrackingCodeService::issue, direct nadat een nieuwe code is opgeslagen.
 */
class SendTrackingCodeMail implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Mislukt de e-mail, dan proberen we het nog twee keer. De code staat ook in "Mijn pakketten". */
    public int $tries = 3;

    public function __construct(public TrackingCode $trackingCode) {}

    /**
     * De wachttijd voor de tweede en derde poging. Laravel leest dit zelf als de taak mislukt.
     *
     * @return list<int> seconden tussen de pogingen
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    /**
     * Zo werkt het: controleert of de code nog geldig is, mailt hem naar de ontvanger van het pakket en legt sent_at vast.
     * Wordt aangeroepen door de queue worker, niet door code van ons.
     */
    public function handle(): void
    {
        // Is er intussen een nieuwe code gekomen, dan heeft het geen zin deze nog te sturen
        if (! $this->trackingCode->refresh()->isValid()) {
            return;
        }

        Mail::to($this->trackingCode->package->recipient_email)->send(new TrackingCodeMail($this->trackingCode));

        $this->trackingCode->update(['sent_at' => now()]);
    }
}
