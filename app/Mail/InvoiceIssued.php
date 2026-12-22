<?php

namespace App\Mail;

use App\Enums\InvoiceKind;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Pirkėjui: sąskaita arba kreditinis dokumentas priede (ToS 5.7). Tik tekstas; tekstas – juodraštis (Q-055). */
final class InvoiceIssued extends Mailable
{
    public function __construct(
        public readonly InvoiceKind $kind,
        public readonly string $number,
        private readonly string $pdf,
        /** Paskyros nebėra (D-480) – į kabinetą nekviečiama. */
        public readonly bool $cabinet = true,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('invoice.mail.'.$this->kind->value.'.subject', ['number' => $this->number]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invoice-issued');
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, $this->number.'.pdf')->withMime('application/pdf')];
    }
}
