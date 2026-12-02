<?php

namespace App\Mail;

use App\Models\TrackingCode;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TrackingCodeMail extends Mailable
{
    public function __construct(public TrackingCode $trackingCode) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Track-and-tracecode voor pakket {$this->trackingCode->package->package_number}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.tracking-code', with: ['package' => $this->trackingCode->package->load('sender')]);
    }
}
