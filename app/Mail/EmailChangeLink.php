<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Laiškas naujam adresui su el. pašto keitimo patvirtinimo nuoroda (D-208). Tik tekstas.
 */
final class EmailChangeLink extends Mailable
{
    public function __construct(
        public readonly string $url,
        public readonly int $hours,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ftdsk.email_change.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.email-change-link');
    }
}
