<?php

namespace App\Services;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Exceptions\PurchaseNotAvailable;
use App\Models\Account;
use App\Support\CheckoutSessionRequest;
use App\Support\Locales;
use App\Support\PurchaseWindow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Iš paskyros ir pasirinkto intervalo – Checkout Session užklausa (B10, D-269, D-483). Langas skaičiuojamas čia, sesijos
 * kūrimo akimirką, o ne rodant formą: forma galėjo stovėti atvira ir riba (48 val.) jau nusitraukti.
 *
 * Kaina: pakviestiems, kol galioja price_locked_until (imtinai paskutinė diena), – atskiras Price (D-269), kitiems –
 * įprastas. Price id – tik iš aplinkos (config ftdsk.billing.prices).
 */
final class CheckoutPlanner
{
    /** Prenumeratos būsenos, kai naujos pirkti negalima: senoji dar gyva arba laukia apmokėjimo. */
    private const array LIVE_SUBSCRIPTION = ['trialing', 'active', 'past_due', 'unpaid', 'incomplete'];

    public function __construct(private readonly PaymentGateway $gateway) {}

    public static function hasLiveSubscription(Account $account): bool
    {
        return $account->stripe_subscription_id !== null && in_array($account->subscription_status, self::LIVE_SUBSCRIPTION, true);
    }

    /**
     * Gyvas raktas (`sk_live_…`, `rk_live_…`) arba `allow_live_events` neleidžia pirkti su juodraštiniu `terms_version` (D-498).
     */
    public function termsBlocked(): bool
    {
        $live = $this->gateway->isLive() || (bool) config('ftdsk.billing.allow_live_events');
        $version = strtolower(trim((string) config('ftdsk.billing.terms_version')));

        return $live && ($version === '' || str_starts_with($version, 'draft'));
    }

    /**
     * Gyvas raktas, o gyvi vebhukai nevykdomi: Stripe pinigus nuskaičiuotų, bet ftdsk+ neįsijungtų ir sąskaitos nebūtų.
     */
    public function liveEventsIgnored(): bool
    {
        return $this->gateway->isLive() && ! (bool) config('ftdsk.billing.allow_live_events');
    }

    public function plan(Account $account, BillingInterval $interval, string $successUrl, string $cancelUrl): CheckoutSessionRequest
    {
        if (self::hasLiveSubscription($account)) {
            throw new PurchaseNotAvailable('The account already has a subscription.');
        }

        if ($account->payment_disputed_at !== null) {
            throw new PurchaseNotAvailable('The account has an open or lost payment dispute.');
        }

        if ($this->termsBlocked()) {
            Log::warning('Billing purchase refused because terms_version is still a draft in live mode.', [
                'terms_version' => (string) config('ftdsk.billing.terms_version'),
                'allow_live_events' => (bool) config('ftdsk.billing.allow_live_events'),
                'live_key' => $this->gateway->isLive(),
            ]);

            throw new PurchaseNotAvailable('Draft terms_version cannot be used in live mode.');
        }

        if ($this->liveEventsIgnored()) {
            Log::error('Billing purchase refused: the Stripe key is live, but STRIPE_ALLOW_LIVE_EVENTS is false.');

            throw new PurchaseNotAvailable('Live payments would not be processed.');
        }

        $start = PurchaseWindow::forAccount($account);

        if (! $start->available) {
            throw new PurchaseNotAvailable('The purchase is not open for this account.');
        }

        return new CheckoutSessionRequest(
            accountId: (string) $account->id,
            interval: $interval,
            priceId: $this->priceId($account, $interval),
            successUrl: $successUrl,
            cancelUrl: $cancelUrl,
            expiresAt: Carbon::now()->addMinutes((int) config('ftdsk.billing.checkout_session_minutes')),
            locale: Locales::ofAccount($account) ?? Locales::default(),
            customerId: $account->stripe_customer_id,
            email: $account->email,
            trialEnd: $start->trialEnd,
            billingAnchor: $start->billingAnchor,
        );
    }

    /** Price id šiai paskyrai ir intervalui: pakviestiems – su kainos garantija (D-269), kitiems – įprastas. */
    public function priceId(Account $account, BillingInterval $interval): string
    {
        $locked = $account->price_locked_until !== null && ! $account->price_locked_until->copy()->endOfDay()->isPast();
        $key = $interval->value.'/'.($locked ? 'invited' : 'normal');
        $priceId = config('ftdsk.billing.prices.'.str_replace('/', '.', $key));

        if (! is_string($priceId) || $priceId === '') {
            throw new PaymentGatewayFailed("Stripe price id is not configured: {$key}.");
        }

        return $priceId;
    }
}
