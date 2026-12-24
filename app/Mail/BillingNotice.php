<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Laiškas apie ftdsk+ mokėjimą: payment_failed arba renewal (D-292, D-485, D-486). Tik tekstas, be nuorodų ir sekimo; tekstas –
 * juodraštis (Q-055). Data – plan_until UTC diena, suma – tik pratęsimo laiške.
 */
final class BillingNotice extends Mailable
{
    public function __construct(public readonly string $kind, public readonly string $date, public readonly string $amount = '') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('billing.mail.'.$this->kind.'.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.billing-notice');
    }
}
