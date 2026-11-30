<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Laiškas su prisijungimo nuoroda (D-073). Tik tekstas: be paveikslėlių ir sekimo.
 */
final class LoginLink extends Mailable
{
    public function __construct(
        public readonly string $url,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ftdsk.login.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.login-link');
    }
}
