<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Senam adresui: el. paštas pakeistas, įrenginiai atjungti (D-208). Tik tekstas, be nuorodų.
 */
final class EmailChanged extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ftdsk.email_change.changed_mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.email-changed');
    }
}
