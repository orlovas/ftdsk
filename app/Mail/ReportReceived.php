<?php

namespace App\Mail;

use App\Support\DisplayTime;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Laiškas pranešėjui: pranešimas gautas (10-LEGAL-PACKAGE 6.5, šablonas A). Tik tekstas.
 */
final class ReportReceived extends Mailable
{
    public readonly string $date;

    public function __construct(
        public readonly string $url,
        Carbon $receivedAt,
    ) {
        $this->date = (string) DisplayTime::format($receivedAt);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ftdsk.report.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.report-received');
    }
}
