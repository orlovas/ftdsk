<?php

namespace App\Services\Billing;

use App\Alerts\AlertSender;

/**
 * Operatoriaus perspėjimai, kaupiami Stripe įvykio transakcijos metu ir siunčiami tik po jos pabaigos (be DB užrakto):
 * `send()` – tik patvirtinus transakciją (atšaukus išvalomi); `sendOnRollback()` – tik jei transakcija atšaukta dėl
 * klaidos (patvirtinus išvalomi). Kviesti tik iš viršutinio lygio StripeEventProcessor::process() (be įdėtų kvietimų).
 */
final class AfterCommitAlerts
{
    /** @var list<array{message: string, failureLog: string, context: array<string, mixed>}> */
    private array $pending = [];

    /** @var list<array{message: string, failureLog: string, context: array<string, mixed>}> */
    private array $onRollback = [];

    public function __construct(private readonly AlertSender $alerts) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function send(string $message, string $failureLog, array $context = []): void
    {
        $this->pending[] = ['message' => $message, 'failureLog' => $failureLog, 'context' => $context];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function sendOnRollback(string $message, string $failureLog, array $context = []): void
    {
        $this->onRollback[] = ['message' => $message, 'failureLog' => $failureLog, 'context' => $context];
    }

    public function flush(): void
    {
        $items = $this->pending;
        $this->pending = [];
        $this->onRollback = [];

        $this->deliver($items);
    }

    public function flushRollback(): void
    {
        $items = $this->onRollback;
        $this->pending = [];
        $this->onRollback = [];

        $this->deliver($items);
    }

    public function clear(): void
    {
        $this->pending = [];
        $this->onRollback = [];
    }

    /**
     * @param  list<array{message: string, failureLog: string, context: array<string, mixed>}>  $items
     */
    private function deliver(array $items): void
    {
        foreach ($items as $item) {
            $this->alerts->send($item['message'], $item['failureLog'], $item['context']);
        }
    }
}
