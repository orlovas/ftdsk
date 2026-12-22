<?php

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Models\Account;
use App\Services\PaymentGateway;
use App\Support\DisplayTime;
use App\Support\Euro;
use App\Support\Locales;
use App\Support\SubscriptionDetails;
use Illuminate\Support\Carbon;

/**
 * Ką kabinetas rodo apie prenumeratą (billing-cabinet): planas, pabaiga, kita suma ir data, kortelė, suplanuotas keitimas ir
 * kurie veiksmai šiuo metu galimi. Datos – plan_until UTC diena (D-486). Suma – sąrašo kaina: pakviestiems kainos garantija
 * (D-269) laiko tą pačią sumą. Kortelę ir suplanuotą keitimą skaito iš Stripe; neatsakė – tai paslepiama, puslapis lieka.
 */
final class SubscriptionOverview
{
    public function __construct(private readonly PaymentGateway $gateway, private readonly Withdrawal $withdrawal, private readonly WithdrawalStatement $statement) {}

    /**
     * @return array{plan: string, lines: list<string>, card: ?string, pending: ?string, canCancel: bool, canResume: bool, canCard: bool, switchTo: ?string, canRevert: bool, withdraw: array{text: string, cents: ?int, receipt: ?string}|null}
     */
    public function for(Account $account, string $locale): array
    {
        $interval = BillingInterval::tryFrom((string) $account->subscription_interval) ?? BillingInterval::Month;
        $live = in_array($account->subscription_status, SubscriptionManager::CANCELLABLE, true) && $account->stripe_subscription_id !== null;
        $cancelled = $account->subscription_cancel_at !== null;
        $trialing = $account->subscription_status === 'trialing';
        $details = $live ? $this->details((string) $account->stripe_subscription_id) : new SubscriptionDetails;
        $pending = $this->pending($details, $locale);
        $end = $account->plan_until === null ? null : $this->date($account->plan_until, $locale);
        $lines = [];

        if ($trialing && $cancelled) {
            $lines[] = $this->text('billing.sub.cancelled_trial');
        } elseif ($trialing) {
            $lines[] = $this->text('billing.sub.trial');
        } elseif ($cancelled && $end !== null) {
            $lines[] = $this->text('billing.sub.cancelled', ['date' => $end]);
        } elseif ($end !== null) {
            $lines[] = $this->text('billing.sub.until', ['date' => $end]);

            // Kita suma – tik veikiančiai prenumeratai: past_due/unpaid kitos datos tikrai nežinome.
            if ($account->subscription_status === 'active') {
                $lines[] = $this->text('billing.sub.next', ['amount' => $details->amountCents === null ? $this->amount($interval, $locale) : Euro::format($details->amountCents, $locale), 'date' => $end]);
            }
        }

        return [
            'plan' => $this->text('billing.sub.plan.'.$interval->value),
            'lines' => $lines,
            'card' => $details->cardBrand === null || $details->cardLast4 === null ? null : $this->text('billing.sub.card', ['card' => ucfirst($details->cardBrand).' •••• '.$details->cardLast4]),
            'pending' => $pending,
            'canCancel' => $live && ! $cancelled,
            'canResume' => $live && $account->subscription_cancel_at?->isFuture() === true && $account->payment_disputed_at === null && ! in_array($account->subscription_status, ['trialing', 'unpaid'], true) && $account->plan_until !== null && ! $account->plan_until->isPast(),
            'canCard' => $live && $account->stripe_customer_id !== null,
            'switchTo' => $live && ! $cancelled && ! $trialing && $account->subscription_status === 'active' && $pending === null
                ? ($interval === BillingInterval::Month ? BillingInterval::Year->value : BillingInterval::Month->value)
                : null,
            'canRevert' => $pending !== null,
            'withdraw' => $this->withdraw($account, $locale),
        ];
    }

    private function details(string $subscriptionId): SubscriptionDetails
    {
        try {
            return $this->gateway->subscriptionDetails($subscriptionId);
        } catch (PaymentGatewayFailed $e) {
            report($e);

            return new SubscriptionDetails;
        }
    }

    /**
     * Paaiškinimas prie mygtuko „Atsisakyti per 14 dienų“ (ToS 12.1); null – teisės nėra.
     * Stripe neatsakė – teisė gali būti, todėl netylima: cents null, mygtuko nėra, bet nurodyta, kur rašyti. Taip pat ir tada,
     * kai pareiškimas pateiktas laiku, o užbaigti jo mygtuku nebegalima (D-503).
     *
     * @return array{text: string, cents: ?int, receipt: ?string}|null
     */
    private function withdraw(Account $account, string $locale): ?array
    {
        $received = $this->received($account);

        try {
            $offer = $this->withdrawal->offer($account);
        } catch (PaymentGatewayFailed $e) {
            report($e);

            return ['text' => $this->text('billing.sub.withdraw_unknown', ['email' => (string) config('ftdsk.landing.contact_email')]), 'cents' => null, 'receipt' => $received];
        }

        if ($offer === null) {
            return $received === null ? null : ['text' => $received, 'cents' => null, 'receipt' => null];
        }

        $text = match (true) {
            $offer->until === null => $this->text('billing.sub.withdraw_free'),
            // Terminas – žmogaus laiku, todėl data formatuojama be date(), kuri verčia į UTC.
            default => $this->text('billing.sub.withdraw_refund', [
                'amount' => Euro::format($offer->refundCents, $locale),
                'date' => $offer->until->copy()->settings(['locale' => $locale])->isoFormat(Locales::dateFormat($locale)),
            ]),
        };

        return [
            'text' => $text,
            'cents' => $offer->refundCents,
            // Kur išsiųsime patvirtinimą; jau gautam pareiškimui antro laiško nebus.
            'receipt' => $received ?? ($account->email === null ? null : $this->text('withdrawal.sent_to', ['email' => $account->email])),
        ];
    }

    private function received(Account $account): ?string
    {
        $since = $this->statement->unfinishedSince($account);

        return $since === null ? null : $this->text('withdrawal.already_received', ['at' => DisplayTime::exact($since), 'email' => (string) config('ftdsk.landing.contact_email')]);
    }

    private function pending(SubscriptionDetails $details, string $locale): ?string
    {
        if ($details->pendingPriceId === null || $details->pendingAt === null) {
            return null;
        }

        foreach (BillingInterval::cases() as $interval) {
            foreach ((array) config('ftdsk.billing.prices.'.$interval->value) as $priceId) {
                if (is_string($priceId) && $priceId !== '' && $priceId === $details->pendingPriceId) {
                    return $this->text('billing.sub.pending', [
                        'date' => $this->date(Carbon::createFromTimestampUTC($details->pendingAt), $locale),
                        'plan' => $this->text('billing.sub.plan.'.$interval->value),
                        'amount' => $details->pendingAmountCents === null ? $this->amount($interval, $locale) : Euro::format($details->pendingAmountCents, $locale),
                    ]);
                }
            }
        }

        return null;
    }

    private function amount(BillingInterval $interval, string $locale): string
    {
        return Euro::format((int) config('ftdsk.landing.price_'.($interval === BillingInterval::Month ? 'monthly' : 'yearly').'_cents'), $locale);
    }

    private function date(Carbon $at, string $locale): string
    {
        return $at->copy()->utc()->settings(['locale' => $locale])->isoFormat(Locales::dateFormat($locale));
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function text(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
