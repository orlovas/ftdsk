<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Laiškas naujai registracijai: nuoroda patvirtina el. paštą ir prijungia pirmą įrenginį (G2). Tik tekstas, be sekimo.
 */
final class VerifyEmail extends Mailable
{
    public function __construct(
        public readonly string $url,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('register.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.verify-email');
    }
}
