<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Pirkėjui: jo atsisakymo per 14 dienų pareiškimas gautas (D-503). Tik tekstas; tekstas – juodraštis (Q-055). Apie grąžinimą
 * nieko netvirtina: laiškas išeina ir tada, kai Stripe neatsakė.
 */
final class WithdrawalReceived extends Mailable
{
    /**
     * @param  string  $account  el. paštas ir, jei yra, galerijų adresas
     * @param  string  $submittedAt  data, laikas ir laiko juosta
     */
    public function __construct(
        public readonly string $account,
        public readonly string $subscriptionId,
        public readonly string $submittedAt,
        public readonly string $contactEmail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('withdrawal.mail.subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.withdrawal-received');
    }
}
