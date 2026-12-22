<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Fotografui: visų albumų eksportas paruoštas (D-450). Tik tekstas. Tekstas – juodraštis (Q-055). */
final class ExportReady extends Mailable
{
    public function __construct(
        public readonly string $url,
        public readonly string $until,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('export.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.export-ready');
    }
}
