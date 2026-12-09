<?php

namespace App\Mail;

use App\Reports\ReportTarget;
use App\Support\DisplayTime;
use App\Support\Locales;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Laiškas pranešėjui: pranešimas gautas (10-LEGAL-PACKAGE 6.5, šablonas A). Tik tekstas. Svetimo domeno adreso laiške nėra
 * (Q-098): pranešėjas ir taip žino, apie ką pranešė, o šlamštininkas negauna ftdsk laiško su savo nuoroda.
 */
final class ReportReceived extends Mailable
{
    public readonly string $date;

    /** Adresas laiške – tik jei jis veda į ftdsk (ReportTarget::pointsHere); kitaip null. */
    public readonly ?string $url;

    public function __construct(string $reportedUrl, Carbon $receivedAt)
    {
        // Patvirtinimas siunčiamas tik lietuviškai net ir po angliško /pranesti (D-320).
        $this->locale(Locales::default());
        $this->date = (string) DisplayTime::format($receivedAt);
        $this->url = ReportTarget::pointsHere($reportedUrl) ? $reportedUrl : null;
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
