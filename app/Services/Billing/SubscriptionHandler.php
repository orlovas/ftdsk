<?php

namespace App\Services\Billing;

use App\Models\Account;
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
    private const array LIVE = ['trialing', 'active', 'past_due', 'unpaid', 'incomplete'];

    public function __construct(private readonly BillingAccounts $accounts, private readonly PlanEnder $ender, private readonly DuplicateSubscriptions $duplicates) {}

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
            if ($event->type !== 'customer.subscription.deleted' && in_array($event->string('status'), self::LIVE, true)) {
                $this->duplicates->resolve($account, $event, $subscriptionId);
            }

            return;
        }

        $status = $event->string('status');

        // Vėlavęs updated/created jau užbaigtos prenumeratos neprikelia jos atgal: id po `deleted` išvalytas, tad be šito
        // `??=` vėl užrištų mirusią prenumeratą ir užblokuotų naują pirkimą.
        if ($account->stripe_subscription_id === null && $event->type !== 'customer.subscription.deleted' && in_array($status, ['canceled', 'incomplete_expired'], true)) {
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
            $this->mirrorCancel($event, $account);
        }

        $account->save();
    }

    private function mirrorCancel(WebhookEvent $event, Account $account): void
    {
        $cancelAt = $event->int('cancel_at');

        if ($event->bool('cancel_at_period_end') === true || $cancelAt !== null) {
            $account->subscription_cancel_at = $cancelAt !== null ? Carbon::createFromTimestampUTC($cancelAt) : ($account->plan_until ?? Carbon::now());

            return;
        }

        $account->subscription_cancel_at = null;
    }

    private function ended(WebhookEvent $event, Account $account): void
    {
        $byClient = $event->string('cancellation_details.reason') === 'cancellation_requested'
            || ($event->string('cancellation_details.reason') === null && $account->subscription_cancel_at !== null);

        $account->stripe_subscription_id = null;

        if (! $byClient) {
            $this->ender->endNow($account);
        }
    }
}
