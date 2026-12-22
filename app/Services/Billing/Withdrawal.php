<?php

namespace App\Services\Billing;

use App\Alerts\AlertSender;
use App\Enums\BuyerType;
use App\Enums\InvoiceKind;
use App\Exceptions\PaymentGatewayFailed;
use App\Exceptions\SubscriptionActionNotAvailable;
use App\Exceptions\WithdrawalAmountChanged;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Services\PaymentGateway;
use App\Support\WithdrawalOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vartotojo atsisakymas per 14 dienų (D-463, ToS 12). Tik privačiam pirkėjui (D-460): žiūrima į išduotos sąskaitos kopiją, nes
 * profilį po pirkimo galima pakeisti. Skaičiuojama nuo pirmo šios prenumeratos mokėjimo; pratęsimams teisės nėra.
 *
 * Eilė – pirma pinigai, tada atšaukimas. Jei po grąžinimo kas nors nutrūktų, klientas pinigus jau turi, o likusį darbą
 * (atšaukti prenumeratą, baigti planą) užbaigs charge.refunded (RefundHandler): grąžinimas pažymėtas prenumeratos id.
 * Atvirkščiai būtų blogiau: be prenumeratos kabinete nebeliktų nuo ko atsisakyti. Kreditinį dokumentą taip pat išduoda jis.
 */
final class Withdrawal
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly SubscriptionCloser $closer,
        private readonly WithdrawalStatement $statement,
        private readonly AlertSender $alerts,
    ) {}

    /**
     * Null – atsisakyti dabar negalima. Ar jau nurašyta, sprendžia tik Stripe sąskaitos: paskyros būsena gali vėluoti
     * (trialing po nurašymo) arba būti active dar nieko nenurašius (D-483).
     *
     * @throws PaymentGatewayFailed
     */
    public function offer(Account $account): ?WithdrawalOffer
    {
        if ($account->stripe_subscription_id === null || $account->payment_disputed_at !== null
            || ! in_array($account->subscription_status, SubscriptionManager::CANCELLABLE, true)) {
            return null;
        }

        $beforePayment = $this->agreedRecently($account);

        // Stripe klausiama tik kai atsisakymas dar įmanomas: puslapis kitaip lauktų jo kiekvieną kartą.
        if (! $beforePayment && ! $this->ownInvoices($account)
            ->where('issued_at', '>=', Carbon::now()->subDays((int) config('ftdsk.billing.withdrawal_days') + 2))->exists()) {
            return null;
        }

        $payment = $this->gateway->firstPayment($account->stripe_subscription_id);

        if ($payment === null) {
            return $beforePayment ? new WithdrawalOffer(0) : null;
        }

        $invoice = $this->ownInvoices($account)->where('stripe_invoice_id', $payment->stripeInvoiceId)->first();

        return $invoice === null ? null : WithdrawalOffer::after(
            $payment,
            Carbon::now(),
            (int) Invoice::query()->where('credits_invoice_id', $invoice->id)->sum('amount_gross'),
        );
    }

    /**
     * Pareiškimas užfiksuojamas ir patvirtinamas laišku prieš bet kokį Stripe veiksmą (D-503): jis pateiktas, net jei grąžinti
     * pinigų dabar nepavyks. Nebaigtą atsisakymą turi matyti operatorius: laišką pirkėjas jau turi, o terminas eina.
     *
     * @param  int|null  $shownCents  suma, kurią klientas matė spausdamas: mažesnės be jo žinios negrąžiname
     *
     * @throws SubscriptionActionNotAvailable
     * @throws WithdrawalAmountChanged
     * @throws PaymentGatewayFailed
     */
    public function withdraw(Account $account, ?int $shownCents = null): void
    {
        $this->receive($account);

        try {
            $this->execute($account, $shownCents);
        } catch (PaymentGatewayFailed|WithdrawalAmountChanged $exception) {
            $this->alertUnfinished($account);

            throw $exception;
        }
    }

    /**
     * Neturinčiam teisės pareiškimas nefiksuojamas. Jei Stripe neatsakė, offer() mūsų duomenis jau patikrino ir teisė gali būti.
     *
     * @throws SubscriptionActionNotAvailable
     * @throws PaymentGatewayFailed
     */
    private function receive(Account $account): void
    {
        try {
            if ($this->offer($account) === null) {
                throw new SubscriptionActionNotAvailable('The withdrawal is not available.');
            }
        } catch (PaymentGatewayFailed $exception) {
            $this->statement->receive($account);
            $this->alertUnfinished($account);

            throw $exception;
        }

        $this->statement->receive($account);
    }

    private function alertUnfinished(Account $account): void
    {
        $this->alerts->send(
            'ftdsk: withdrawal (14 days) of account '.$account->id.' is received but not finished. If the customer does not repeat it today, refund and cancel in Stripe by hand.',
            'Unfinished withdrawal alert not delivered.',
            ['account' => $account->id],
        );
    }

    /**
     * @throws SubscriptionActionNotAvailable
     * @throws WithdrawalAmountChanged
     * @throws PaymentGatewayFailed
     */
    private function execute(Account $account, ?int $shownCents): void
    {
        DB::transaction(function () use ($account, $shownCents): void {
            $locked = Account::query()->lockForUpdate()->findOrFail($account->id);
            $offer = $this->offer($locked) ?? throw new SubscriptionActionNotAvailable('The withdrawal is not available.');

            if ($shownCents !== null && $offer->refundCents < $shownCents) {
                throw new WithdrawalAmountChanged('The refund is smaller than the one shown.');
            }

            if ($offer->payment !== null) {
                $this->gateway->refundWithdrawal($offer->payment->stripeInvoiceId, $offer->refundCents, (string) $locked->stripe_subscription_id);
            }

            // Nieko nenurašius nemokamas laikotarpis lieka; past_due ir unpaid jo nebeturi – ten tik atidėjimas laukiant pinigų.
            if ($offer->payment === null && in_array($locked->subscription_status, ['trialing', 'active'], true)) {
                $this->closer->cancelNow((string) $locked->stripe_subscription_id);
                $locked->subscription_cancel_at = Carbon::now();
            } else {
                $this->closer->closeNow($locked);
            }

            $locked->save();
        });
    }

    /** Sutartis sudaryta ne seniau kaip prieš 14 dienų (paskutinė diena – visa, Vilniaus laiku) ir dar neatšaukta. */
    private function agreedRecently(Account $account): bool
    {
        $profile = BillingProfile::query()->find($account->id);
        $since = Carbon::now((string) config('ftdsk.display_timezone'))->subDays((int) config('ftdsk.billing.withdrawal_days'))->startOfDay();

        return $account->subscription_cancel_at === null && $profile?->buyer_type === BuyerType::Person
            && $profile->terms_accepted_at?->greaterThanOrEqualTo($since) === true;
    }

    /**
     * @return Builder<Invoice>
     */
    private function ownInvoices(Account $account): Builder
    {
        return Invoice::query()->where('account_id', $account->id)->where('kind', InvoiceKind::Invoice)->where('buyer_type', BuyerType::Person);
    }
}
