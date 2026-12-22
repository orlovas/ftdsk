<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Models\Account;
use App\Services\PaymentGateway;
use Illuminate\Support\Carbon;

/**
 * customer.subscription.created|updated|deleted: paskyros veidrodis (būsena, kliento atšaukimas) ir prenumeratos pabaiga.
 * Planą kelia tik invoice.paid; čia plan_until pasikeičia vienintelį kartą – kai prenumerata baigėsi dėl neapmokėjimo (D-485).
 *
 * - created/updated: subscription_status = Stripe būsena; cancel_at_period_end = true → subscription_cancel_at (D-267), false →
 *   nuimama. plan_until nejudinamas.
 * - deleted: kliento atšaukimas (cancellation_details.reason = cancellation_requested arba jau užrašytas subscription_cancel_at)
 *   plan_until neliečia: ftdsk+ galioja iki apmokėtos pabaigos. Kitaip – neapmokėjimas: plan_until = dabar (PlanEnder).
 * - Kita nei užrašytoji gyva prenumerata – dublis (D-491): DuplicateSubscriptions; kitos nei užrašytoji prenumeratos įvykiai
 *   paskyros veidrodžio nekeičia.
 */
final class SubscriptionHandler implements WebhookHandler
{
    public const array DEAD = ['canceled', 'incomplete_expired'];

    public const array ESTABLISHED = ['trialing', 'active', 'past_due', 'unpaid'];

    public function __construct(private readonly BillingAccounts $accounts, private readonly PlanEnder $ender, private readonly DuplicateSubscriptions $duplicates, private readonly PaymentGateway $gateway) {}

    public function handle(WebhookEvent $event): void
    {
        $subscriptionId = $event->string('id');

        if ($subscriptionId === null) {
            return;
        }

        $account = $this->accounts->lock($event->string('customer'), $subscriptionId, $event->string('metadata.account_id'));

        if ($account === null) {
            return;
        }

        if ($account->stripe_subscription_id !== null && $account->stripe_subscription_id !== $subscriptionId) {
            $incomingStatus = $event->string('status');

            // `incomplete` niekada nenugali ir neišstumia kitos gyvos prenumeratos: Stripe pats ją uždarys kaip incomplete_expired.
            if ($event->type !== 'customer.subscription.deleted' && in_array($incomingStatus, self::ESTABLISHED, true)) {
                $this->duplicates->resolve($account, $event, $subscriptionId);
            }

            return;
        }

        $status = $event->string('status');

        // Vėlavęs updated/created jau užbaigtos prenumeratos neprikelia jos atgal: id po `deleted` išvalytas, tad be šito
        // `??=` vėl užrištų mirusią prenumeratą ir užblokuotų naują pirkimą.
        if ($account->stripe_subscription_id === null && $event->type !== 'customer.subscription.deleted'
            && (in_array($status, self::DEAD, true) || $this->endedMeanwhile($account, $subscriptionId))) {
            return;
        }

        $account->stripe_customer_id ??= $event->string('customer');
        $account->stripe_subscription_id ??= $subscriptionId;

        if ($status !== null) {
            $account->subscription_status = $status;
        }

        if ($event->type === 'customer.subscription.deleted') {
            $this->ended($event, $account);
        } else {
            self::mirrorCancel($event, $account);
        }

        $account->save();
    }

    public static function mirrorCancel(WebhookEvent $event, Account $account): void
    {
        $cancelAt = $event->int('cancel_at');

        if ($event->bool('cancel_at_period_end') === true || $cancelAt !== null) {
            $account->subscription_cancel_at = $cancelAt !== null ? Carbon::createFromTimestampUTC($cancelAt) : ($account->plan_until ?? Carbon::now());

            return;
        }

        $account->subscription_cancel_at = null;
    }

    public static function intervalFrom(WebhookEvent $event): ?string
    {
        return self::matchInterval(
            $event->string('items.data.0.price.id'),
            $event->string('items.data.0.price.recurring.interval'),
        )?->value;
    }

    public static function matchInterval(?string $priceId, ?string $recurringInterval): ?BillingInterval
    {
        if ($priceId !== null) {
            foreach (BillingInterval::cases() as $interval) {
                foreach ((array) config('ftdsk.billing.prices.'.$interval->value) as $configured) {
                    if (is_string($configured) && $configured !== '' && $configured === $priceId) {
                        return $interval;
                    }
                }
            }
        }

        return BillingInterval::tryFrom((string) $recurringInterval);
    }

    /**
     * Įvykis sako „active“, o ta prenumerata po jo jau baigta (atsisakymas, ginčas): susikeitusių vietomis įvykių būsena sena.
     * Stripe klausiama tik kai paskyros paskutinė prenumerata atšaukta – tada atėjusi yra arba ji pati, arba naujas pirkimas.
     */
    private function endedMeanwhile(Account $account, string $subscriptionId): bool
    {
        return in_array($account->subscription_status, self::DEAD, true)
            && in_array($this->gateway->subscriptionSnapshot($subscriptionId)->status, self::DEAD, true);
    }

    private function ended(WebhookEvent $event, Account $account): void
    {
        $byClient = $event->string('cancellation_details.reason') === 'cancellation_requested'
            || ($event->string('cancellation_details.reason') === null && $account->subscription_cancel_at !== null);

        $account->stripe_subscription_id = null;
        $account->subscription_cancel_at = null;
        $account->subscription_interval = null;

        if (! $byClient) {
            $this->ender->endNow($account);
        }
    }
}
