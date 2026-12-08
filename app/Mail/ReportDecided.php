<?php

namespace App\Mail;

use App\Enums\ReportStatus;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sprendimas pranešėjui (šablonas B). Tik tekstas.
 */
final class ReportDecided extends Mailable
{
    public readonly string $decision;

    public function __construct(
        public readonly string $url,
        ReportStatus $status,
        public readonly string $reason,
    ) {
        $this->decision = (string) __('ftdsk.report.decision.'.$status->value);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('ftdsk.report.decision.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.report-decided');
    }
}
