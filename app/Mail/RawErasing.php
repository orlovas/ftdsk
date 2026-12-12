<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Laiškas, kad netrukus bus ištrinti RAW po ftdsk+ pabaigos (Q-103). Tik tekstas, be nuorodų ir sekimo. Tekstas –
 * juodraštis (Q-055).
 */
final class RawErasing extends Mailable
{
    /** @param  list<string>  $albums */
    public function __construct(
        public readonly int $days,
        public readonly string $date,
        public readonly array $albums,
        public readonly ?string $contactEmail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('plan.raw_mail.subject', ['days' => $this->days]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.raw-erasing');
    }
}
