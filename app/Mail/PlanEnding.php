<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Laiškas, kad netrukus baigiasi ftdsk+ (D-327). Tik tekstas, be nuorodų ir sekimo. Tekstas – juodraštis (Q-055).
 */
final class PlanEnding extends Mailable
{
    public function __construct(
        public readonly int $days,
        public readonly string $date,
        public readonly string $freeQuota,
        public readonly int $freeFileMb,
        public readonly ?string $contactEmail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('plan.mail.subject', ['days' => $this->days]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.plan-ending');
    }
}
