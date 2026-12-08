<?php

namespace App\Mail;

use App\Support\DisplayTime;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Motyvai fotografui (DSA 17 str., šablonas C). Atsakymas į laišką – paprieštaravimas, todėl Reply-To – kontaktinis punktas
 * (D-274). Tik tekstas.
 */
final class AlbumBlocked extends Mailable
{
    public readonly string $date;

    public function __construct(
        public readonly string $title,
        public readonly string $url,
        Carbon $blockedAt,
        public readonly string $reason,
    ) {
        $this->date = (string) DisplayTime::format($blockedAt);
    }

    public function envelope(): Envelope
    {
        $contact = (string) config('ftdsk.landing.contact_email');

        return new Envelope(
            subject: __('ftdsk.blocked.mail.subject'),
            replyTo: $contact === '' ? [] : [new Address($contact)],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.album-blocked');
    }
}
