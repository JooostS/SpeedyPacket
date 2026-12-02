<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * De uitnodiging voor een nieuw account met een tijdelijk wachtwoord (UC-35 stap 3).
 */
class UserInvitationMail extends Mailable
{
    public function __construct(public User $user, public string $temporaryPassword) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Uw account bij '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.user-invitation');
    }
}
