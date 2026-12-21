<?php

namespace Tests\Feature\Billing;

use App\Exceptions\PaymentGatewayFailed;
use App\Services\StripePaymentGateway;
use Tests\TestCase;

/**
 * Stripe Checkout adresas užrašytas vienoje vietoje (config ftdsk.billing.checkout_host): iš jo skaito ir CSP form-action
 * (D-484), ir šliuzo adreso patikra. Keičiant ten, keičiasi abu.
 */
class BillingHostTest extends TestCase
{
    public function test_the_default_host_is_stripe_checkout(): void
    {
        $this->assertSame('https://checkout.stripe.com', config('ftdsk.billing.checkout_host'));
    }

    public function test_the_content_security_policy_takes_the_host_from_the_config(): void
    {
        config(['ftdsk.billing.checkout_host' => 'https://checkout.example.test']);

        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("form-action 'self' https://checkout.example.test;", $policy);
        $this->assertStringNotContainsString('checkout.stripe.com', $policy);
    }

    public function test_the_content_security_policy_normalizes_checkout_host_to_its_origin(): void
    {
        config(['ftdsk.billing.checkout_host' => 'https://checkout.example.test/c/pay/']);

        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("form-action 'self' https://checkout.example.test;", $policy);
        $this->assertStringNotContainsString('/c/pay/', $policy);
    }

    public function test_the_gateway_accepts_only_the_configured_host(): void
    {
        config(['ftdsk.billing.checkout_host' => 'https://checkout.example.test']);

        $this->assertSame('https://checkout.example.test/c/pay/cs_1', StripePaymentGateway::redirectFrom('cs_1', 'https://checkout.example.test/c/pay/cs_1')->url);

        $this->expectException(PaymentGatewayFailed::class);
        StripePaymentGateway::redirectFrom('cs_1', 'https://checkout.stripe.com/c/pay/cs_1');
    }
}
