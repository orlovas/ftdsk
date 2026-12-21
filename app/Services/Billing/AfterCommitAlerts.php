<?php

namespace App\Services\Billing;

use App\Alerts\AlertSender;

/**
 * Operatoriaus perspėjimai, kaupiami Stripe įvykio transakcijos metu ir siunčiami tik po jos patvirtinimo (be DB užrakto).
 * Jei transakcija atšaukiama, eilė išvaloma ir melagingas perspėjimas neišeina. Kviesti tik iš viršutinio lygio
 * StripeEventProcessor::process() (be įdėtų kvietimų).
 */
final class AfterCommitAlerts
{
    /** @var list<array{message: string, failureLog: string, context: array<string, mixed>}> */
    private array $pending = [];

    public function __construct(private readonly AlertSender $alerts) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function send(string $message, string $failureLog, array $context = []): void
    {
        $this->pending[] = ['message' => $message, 'failureLog' => $failureLog, 'context' => $context];
    }

    public function flush(): void
    {
        $items = $this->pending;
        $this->pending = [];

        foreach ($items as $item) {
            $this->alerts->send($item['message'], $item['failureLog'], $item['context']);
        }
    }

    public function clear(): void
    {
        $this->pending = [];
    }
}
