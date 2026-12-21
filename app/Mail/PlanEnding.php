<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Laiškas, kad netrukus baigiasi ar šiandien baigėsi ftdsk+ (D-327, D-456). Tik tekstas, be sekimo; vienintelė nuoroda –
 * į pirkimą, kai jis įjungtas (D-464). Tekstas – juodraštis (Q-055).
 */
final class PlanEnding extends Mailable
{
    public function __construct(
        public readonly int $days,
        public readonly string $date,
        public readonly string $freeQuota,
        public readonly int $freeFileMb,
        public readonly ?string $contactEmail,
        /** @var list<string> galerijos su RAW (D-373) */
        public readonly array $rawAlbums = [],
        public readonly int $rawDays = 0,
        public readonly ?string $billingUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->days === 0
            ? __('plan.mail.subject_ended')
            : __('plan.mail.subject', ['days' => $this->days]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plan-ending');
    }
}
