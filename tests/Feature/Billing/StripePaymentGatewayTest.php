<?php

namespace Tests\Feature\Billing;

use App\Enums\BillingInterval;
use App\Exceptions\PaymentGatewayFailed;
use App\Services\StripePaymentGateway;
use App\Support\CheckoutSessionRequest;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Stripe adapterio dalis, kuriai tinklo nereikia (D-482): tuščias raktas ir grąžinto adreso patikra – vienintelė apsauga nuo
 * atviro nukreipimo. Paties SDK iškvietimas tikrinamas tik gyvai test režime (PR aprašas).
 */
class StripePaymentGatewayTest extends TestCase
{
    public function test_without_a_key_nothing_is_sent_and_the_message_names_no_key(): void
    {
        $request = new CheckoutSessionRequest('acc', BillingInterval::Month, 'price_m', 'https://ftd.test/ok', 'https://ftd.test/no', Carbon::now()->addHour(), 'lt');

        try {
            (new StripePaymentGateway(''))->createCheckoutSession($request);
            $this->fail('A missing key must stop the call.');
        } catch (PaymentGatewayFailed $e) {
            $this->assertSame('The Stripe secret key is not configured.', $e->getMessage());
        }
    }

    public function test_a_checkout_address_is_accepted_with_the_session_id(): void
    {
        $redirect = StripePaymentGateway::redirectFrom('cs_test_1', 'https://checkout.stripe.com/c/pay/cs_test_1#fid%2Fabc');

        $this->assertSame('cs_test_1', $redirect->sessionId);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_1#fid%2Fabc', $redirect->url);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function foreignAddresses(): array
    {
        return [
            'no address' => [null],
            'not a string' => [['https://checkout.stripe.com/x']],
            'plain http' => ['http://checkout.stripe.com/c/pay/x'],
            'another host with the prefix as a subdomain' => ['https://checkout.stripe.com.evil.test/c/pay/x'],
            'user info trick' => ['https://checkout.stripe.com@evil.test/c/pay/x'],
            'another stripe host' => ['https://billing.stripe.com/p/session/x'],
            'empty' => [''],
        ];
    }

    public function test_is_live_detects_only_live_secret_keys(): void
    {
        $this->assertTrue((new StripePaymentGateway('sk_live_example'))->isLive());
        $this->assertFalse((new StripePaymentGateway('sk_test_example'))->isLive());
        $this->assertFalse((new StripePaymentGateway(''))->isLive());
    }

    public function test_a_restricted_live_key_is_live_too(): void
    {
        $this->assertTrue((new StripePaymentGateway('rk_live_example'))->isLive());
        $this->assertFalse((new StripePaymentGateway('rk_test_example'))->isLive());
    }

    #[DataProvider('foreignAddresses')]
    public function test_any_other_address_is_refused(mixed $url): void
    {
        $this->expectException(PaymentGatewayFailed::class);

        StripePaymentGateway::redirectFrom('cs_test_1', $url);
    }
}
