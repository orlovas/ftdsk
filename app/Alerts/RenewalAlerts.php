<?php

namespace App\Alerts;

/**
 * Prenumerata gyva, o Stripe apie pratęsimo mokėjimą nieko nepranešė, ir paskyra tapo Free: beveik visada tai neveikiantys
 * vebhukai, o pinigai gal nuskaityti. Klientui laiškas nesiunčiamas, todėl apie tai turi sužinoti operatorius. Žinutėje tik
 * paskyrų id (D-259).
 */
final class RenewalAlerts
{
    public function __construct(private readonly AlertSender $sender) {}

    /**
     * @param  list<string>  $accountIds
     */
    public function noPaymentEvent(array $accountIds): bool
    {
        return $this->sender->send(
            'ftdsk: no payment event from Stripe, these renewing accounts became Free: '.implode(', ', $accountIds).'. Check the webhooks.',
            'Renewal alert not delivered.',
            ['accounts' => $accountIds],
        );
    }
}
