<?php

namespace App\Http\Controllers;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Exceptions\SubscriptionActionNotAvailable;
use App\Exceptions\WithdrawalAmountChanged;
use App\Http\CurrentDevice;
use App\Http\Middleware\EnsureBillingEnabled;
use App\Services\Billing\SubscriptionManager;
use App\Services\Billing\Withdrawal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\ValidationException;

/**
 * Prenumeratos veiksmai kabinete (billing-cabinet): atšaukti, tęsti, keisti kortelę, mėnuo ↔ metai. Visa logika – SubscriptionManager;
 * čia tik užklausa, atsakymas ir klaidos. Už tos pačios vėliavos kaip pirkimas (D-492). Planą keičia tik withdraw().
 */
class BillingSubscriptionController extends Controller implements HasMiddleware
{
    /**
     * @return list<string>
     */
    public static function middleware(): array
    {
        return [EnsureBillingEnabled::class];
    }

    public function cancel(Request $request, SubscriptionManager $manager): RedirectResponse
    {
        return $this->act($request, 'cancelled', fn () => $manager->cancel(CurrentDevice::of($request)->account));
    }

    /** Vartotojo atsisakymas per 14 dienų (ToS 12): vienintelis kabineto veiksmas, kuris baigia planą iš karto. */
    public function withdraw(Request $request, Withdrawal $withdrawal): RedirectResponse
    {
        try {
            $withdrawal->withdraw(CurrentDevice::of($request)->account, $request->has('refund') ? $request->integer('refund') : null);
        } catch (WithdrawalAmountChanged) {
            return redirect()->route('app.billing')->withErrors(['subscription' => __('billing.sub.error.amount_changed')]);
        } catch (SubscriptionActionNotAvailable) {
            return $this->unavailable();
        } catch (PaymentGatewayFailed $e) {
            report($e);

            // Pareiškimas jau gautas (D-503): bendras „pabandyk dar kartą“ nutylėtų, kad laiškas išsiųstas.
            return redirect()->route('app.billing')->withErrors(['gateway' => __('withdrawal.received_not_finished', ['email' => (string) config('ftdsk.landing.contact_email')])]);
        }

        return redirect()->route('app.billing')->with('billing_done', 'withdrawn');
    }

    public function resume(Request $request, SubscriptionManager $manager): RedirectResponse
    {
        return $this->act($request, 'resumed', fn () => $manager->resume(CurrentDevice::of($request)->account));
    }

    public function interval(Request $request, SubscriptionManager $manager): RedirectResponse
    {
        $value = $request->input('interval');
        $interval = is_string($value) ? BillingInterval::tryFrom($value) : null;

        if ($interval === null) {
            throw ValidationException::withMessages(['interval' => __('billing.error.invalid')]);
        }

        return $this->act($request, 'interval', fn () => $manager->changeInterval(CurrentDevice::of($request)->account, $interval));
    }

    public function revert(Request $request, SubscriptionManager $manager): RedirectResponse
    {
        return $this->act($request, 'reverted', fn () => $manager->revertIntervalChange(CurrentDevice::of($request)->account));
    }

    public function card(Request $request, SubscriptionManager $manager): RedirectResponse
    {
        try {
            $redirect = $manager->cardUpdate(CurrentDevice::of($request)->account, route('app.billing', ['card' => 'sent']), route('app.billing'));
        } catch (SubscriptionActionNotAvailable) {
            return $this->unavailable();
        } catch (PaymentGatewayFailed $e) {
            return $this->gatewayFailed($e);
        }

        return redirect()->away($redirect->url);
    }

    /**
     * @param  callable(): mixed  $action
     */
    private function act(Request $request, string $done, callable $action): RedirectResponse
    {
        try {
            $action();
        } catch (SubscriptionActionNotAvailable) {
            return $this->unavailable();
        } catch (PaymentGatewayFailed $e) {
            return $this->gatewayFailed($e);
        }

        return redirect()->route('app.billing')->with('billing_done', $done);
    }

    private function unavailable(): RedirectResponse
    {
        return redirect()->route('app.billing')->withErrors(['subscription' => __('billing.sub.error.unavailable')]);
    }

    private function gatewayFailed(PaymentGatewayFailed $e): RedirectResponse
    {
        report($e);

        return redirect()->route('app.billing')->withErrors(['gateway' => __('billing.error.gateway')]);
    }
}
