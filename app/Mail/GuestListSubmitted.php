<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Fotografui: svečias pateikė atranką (F3). Tik tekstas. */
final class GuestListSubmitted extends Mailable
{
    public function __construct(
        public readonly string $title,
        public readonly string $email,
        public readonly int $count,
        public readonly int $limit,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ftdsk.favorites.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.guest-list-submitted');
    }
}
