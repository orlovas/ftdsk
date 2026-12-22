<?php

namespace App\Http\Controllers;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Exceptions\PurchaseNotAvailable;
use App\Http\CurrentDevice;
use App\Http\Middleware\EnsureBillingEnabled;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Models\Invoice;
use App\Services\Billing\SubscriptionOverview;
use App\Services\BillingProfileSaver;
use App\Services\CheckoutPlanner;
use App\Services\PaymentGateway;
use App\Support\Euro;
use App\Support\Locales;
use App\Support\PurchaseStart;
use App\Support\PurchaseWindow;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Locale;

/**
 * „Rinktis ftdsk+“ kabinete (B4, B10, D-479, D-483): pirkėjo forma, Checkout Session sukūrimas ir grįžimas iš Stripe.
 * Planas čia nekeičiamas niekada: plan_until rašo tik Stripe vebhukas apmokėjus (docs/billing.md).
 */
class BillingController extends Controller implements HasMiddleware
{
    private const array FORM_FIELDS = ['buyer_type', 'name', 'country', 'company_code', 'vat_code', 'address', 'terms', 'immediate_start'];

    /**
     * Vėliava D-492: išjungus, visi pirkimo ekranai – 404. Čia, ne routes/web.php: raudonos zonos failo liesti nereikia.
     *
     * @return list<string>
     */
    public static function middleware(): array
    {
        return [EnsureBillingEnabled::class];
    }

    public function show(Request $request, SubscriptionOverview $overview, CheckoutPlanner $planner): View
    {
        $account = CurrentDevice::of($request)->account;
        $start = PurchaseWindow::forAccount($account);
        $subscribed = CheckoutPlanner::hasLiveSubscription($account);
        $disputed = $account->payment_disputed_at !== null;
        $termsBlocked = $planner->termsBlocked();
        $incomplete = $subscribed && $account->subscription_status === 'incomplete';
        $locale = app()->getLocale();

        $rows = [];
        foreach (BillingInterval::cases() as $interval) {
            $amount = $this->money($interval, $locale);
            $rows[] = [
                'interval' => $interval,
                'label' => __('billing.interval.'.$interval->value, ['price' => $amount]),
                'window' => $this->windowText($start, $amount, $locale),
            ];
        }

        return view('app.billing', [
            'rows' => $rows,
            'form' => $start->available && ! $subscribed && ! $disputed && ! $termsBlocked,
            'subscribed' => $subscribed,
            'disputed' => $disputed,
            'termsBlocked' => $termsBlocked,
            'incomplete' => $incomplete,
            'sub' => $subscribed && ! $incomplete && $account->stripe_subscription_id !== null ? $overview->for($account, $locale) : null,
            'opens' => $start->opensAt === null ? null : __('billing.window.opens_at', [
                'date' => $this->date($start->opensAt, $locale),
                'days' => (int) config('ftdsk.billing.window_days'),
            ]),
            'profile' => BillingProfile::query()->find($account->id),
            'countries' => $this->countries($locale),
            'invoices' => $this->invoices($account, $locale),
        ]);
    }

    /**
     * @return list<array{number: string, about: string, url: ?string}>
     */
    private function invoices(Account $account, string $locale): array
    {
        return array_values(Invoice::query()->where('account_id', $account->id)->orderByDesc('issued_at')->orderByDesc('id')->get()
            ->map(fn (Invoice $invoice): array => [
                'number' => $invoice->full_number,
                'about' => __('invoice.list.about', [
                    'title' => __('invoice.title.'.$invoice->kind->value),
                    'date' => $invoice->issuedOn(),
                    'amount' => Euro::exact($invoice->signedCents(), $locale),
                ]),
                'url' => $invoice->pdf_path === null ? null : route('app.billing.invoice', ['invoice' => $invoice->id]),
            ])->all());
    }

    /**
     * Langas skaičiuojamas iš naujo čia, ne tik rodant formą: ji galėjo stovėti atvira, o riba tuo tarpu nusitraukti (D-483).
     * Profilis rašomas prieš Stripe iškvietimą, bet po lango ir kainos patikros: sutikimo įrašas lieka, o nepavykus galima bandyti dar kartą.
     */
    public function checkout(Request $request, CheckoutPlanner $planner, BillingProfileSaver $profiles, PaymentGateway $gateway): RedirectResponse
    {
        $account = CurrentDevice::of($request)->account;
        $value = $request->input('interval');
        $interval = is_string($value) ? BillingInterval::tryFrom($value) : null;

        if ($interval === null) {
            throw ValidationException::withMessages(['interval' => __('billing.error.invalid')]);
        }

        try {
            $session = $planner->plan($account, $interval, route('app.billing.return'), route('app.billing'));
        } catch (PurchaseNotAvailable) {
            return redirect()->route('app.billing')->withErrors(['purchase' => __('billing.error.unavailable')]);
        } catch (PaymentGatewayFailed $e) {
            return $this->gatewayFailed($e);
        }

        $profiles->save($account, $request->only(self::FORM_FIELDS));

        try {
            $customerId = $account->stripe_customer_id;

            if ($customerId === null) {
                $created = $gateway->ensureCustomer((string) $account->id, $account->email);
                Account::query()->whereKey($account->id)->whereNull('stripe_customer_id')->update(['stripe_customer_id' => $created]);
                $stored = Account::query()->whereKey($account->id)->value('stripe_customer_id');
                $customerId = is_string($stored) && $stored !== '' ? $stored : $created;
            }

            $gateway->expireOpenCheckoutSessions($customerId);
            $redirect = $gateway->createCheckoutSession($session->withCustomer($customerId));
        } catch (PaymentGatewayFailed $e) {
            return $this->gatewayFailed($e);
        }

        return redirect()->away($redirect->url);
    }

    /** Pirkėjas grįžo iš Stripe: tik „laukiame patvirtinimo“. Apmokėjimą patvirtina vebhukas, ne šis puslapis. */
    public function returned(): View
    {
        return view('app.billing-return');
    }

    private function gatewayFailed(PaymentGatewayFailed $e): RedirectResponse
    {
        report($e);

        return redirect()->route('app.billing')->withInput()->withErrors(['gateway' => __('billing.error.gateway')]);
    }

    private function windowText(PurchaseStart $start, string $amount, string $locale): string
    {
        return match (true) {
            $start->billingAnchor !== null => __('billing.window.anchored', ['amount' => $amount, 'date' => $this->date($start->billingAnchor, $locale)]),
            $start->trialEnd !== null => __('billing.window.trial', ['amount' => $amount, 'date' => $this->date($start->trialEnd, $locale)]),
            default => __('billing.window.charge_now', ['amount' => $amount]),
        };
    }

    /** Data žmogui – plan_until data (D-486), kaip AccountTerms::date, ne Vilniaus laiku. */
    private function date(Carbon $at, string $locale): string
    {
        return $at->copy()->utc()->settings(['locale' => $locale])->isoFormat(Locales::dateFormat($locale));
    }

    /** Sąrašo kaina (D-269: pakviestiems ta pati 19,90 € ir 199 €). */
    private function money(BillingInterval $interval, string $locale): string
    {
        return Euro::format((int) config('ftdsk.landing.price_'.($interval === BillingInterval::Month ? 'monthly' : 'yearly').'_cents'), $locale);
    }

    /**
     * @return array<string, string> šalies kodas => pavadinimas sąsajos kalba
     */
    private function countries(string $locale): array
    {
        $names = [];
        foreach ((array) config('ftdsk.billing.countries') as $code) {
            $names[(string) $code] = (string) Locale::getDisplayRegion('-'.$code, $locale);
        }

        return $names;
    }
}
