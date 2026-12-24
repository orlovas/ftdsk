<?php

namespace Tests\Feature\Lang;

use App\Enums\Plan;
use App\Exceptions\PaymentGatewayFailed;
use App\Jobs\SendBillingNotice;
use App\Mail\BillingNotice;
use App\Models\Account;
use App\Services\Billing\Renewal;
use App\Services\Billing\SubscriptionManager;
use App\Services\PaymentGateway;
use App\Support\FirstPayment;
use App\Support\SubscriptionDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakePaymentGateway;
use Tests\Support\InvoiceFixtures;
use Tests\Support\LithuanianLeftovers;
use Tests\TestCase;

/**
 * D-331, D-488: ftdsk+ pirkimas, prenumerata ir laiškai apie mokėjimą, kai accounts.locale = 'en'.
 */
class EnglishBillingTest extends TestCase
{
    use LithuanianLeftovers;
    use RefreshDatabase;

    private FakePaymentGateway $gateway;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-04-12 09:00:00');
        config([
            'ftdsk.billing.enabled' => true,
            'ftdsk.billing.prices' => ['month' => ['normal' => 'price_m', 'invited' => 'price_mi'], 'year' => ['normal' => 'price_y', 'invited' => 'price_yi']],
        ]);
        $this->gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $this->gateway);

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->forceFill(['locale' => 'en', 'email' => 'jonas@example.com'])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_purchase_form_and_its_errors_are_english(): void
    {
        $this->english(route('app.billing'))
            ->assertSeeText('Choose ftdsk+')
            ->assertSeeText('€19.90 per month')
            ->assertSeeText('€199 per year')
            ->assertSeeText('Lithuania')
            ->assertSeeText('I agree to the terms of service and the privacy policy.')
            ->assertSeeText('I understand that if I withdraw within 14 days, I will pay only for the days already used.');

        $errors = $this->followingRedirects()->asDevice($this->device)->from(route('app.billing'))
            ->post(route('app.billing.checkout'), ['interval' => 'month', 'buyer_type' => 'person', 'country' => 'LT'])
            ->assertOk()
            ->assertSeeText('Fill in this field.')
            ->assertSeeText('You need to agree to the terms and the privacy policy.')
            ->assertSeeText('This box must be ticked');
        $this->assertSame([], $this->lithuanianLeftovers((string) $errors->getContent()));

        $this->english(route('app.billing.return'))->assertSeeText('We are waiting for the payment system');
    }

    public function test_before_the_window_opens_the_page_says_when_in_english(): void
    {
        $this->account->forceFill(['plan' => Plan::Plus, 'plan_until' => '2028-03-31 23:59:59'])->save();

        $this->english(route('app.billing'))->assertSeeText('30 days before your current ftdsk+ ends.');

        $this->account->forceFill(['plan_until' => Carbon::now()->addDays(20)])->save();
        $this->english(route('app.billing'))->assertSeeText('Until then you can cancel without paying anything.');

        $this->account->forceFill(['plan_until' => Carbon::now()->addHours(20)])->save();
        $this->english(route('app.billing'))->assertSeeText('and we charge nothing yet.');
    }

    public function test_the_states_of_the_subscription_are_english(): void
    {
        $this->subscribe();
        InvoiceFixtures::invoice($this->account, ['service_from' => '2027-04-12', 'service_to' => '2027-05-12', 'stripe_invoice_id' => 'in_1', 'stripe_charge_id' => null, 'issued_at' => '2027-04-12 09:00:00']);
        $paid = Carbon::now()->getTimestamp();
        $this->gateway->firstPayments['sub_1'] = new FirstPayment('in_1', 1990, $paid, $paid, Carbon::parse('2027-05-12 09:00:00', 'UTC')->getTimestamp());
        $this->gateway->details['sub_1'] = new SubscriptionDetails('visa', '4242');

        $this->english(route('app.billing'))
            ->assertSeeText('Monthly subscription')
            ->assertSeeText('Card: Visa •••• 4242')
            ->assertSeeText('Next charge: €19.90')
            ->assertSeeText('Cancel ftdsk+')
            ->assertSeeText('Switch to the yearly subscription')
            ->assertSeeText('Withdraw within 14 days')
            ->assertSeeText('We will refund €19.90 to your card')
            ->assertSeeText('Yes, I withdraw');

        $this->gateway->details['sub_1'] = new SubscriptionDetails(null, null, 'price_y', Carbon::parse('2027-05-12', 'UTC')->getTimestamp());
        $this->english(route('app.billing'))
            ->assertSeeText('your subscription becomes "Yearly subscription": €199.')
            ->assertSeeText('Cancel the switch');

        $this->gateway->fails = true;
        $this->english(route('app.billing'))->assertSeeText('an email also counts as a withdrawal');
        $this->gateway->fails = false;

        foreach (['cancelled', 'withdrawn', 'resumed', 'interval', 'reverted'] as $done) {
            $this->withSession(['billing_done' => $done]);
            $this->english(route('app.billing').'?card=sent')
                ->assertSeeText((string) trans('billing.sub.done.'.$done, [], 'en'))
                ->assertSeeText('Your card was passed to the payment system');
        }

        $this->account->forceFill(['subscription_status' => 'trialing'])->save();
        $this->english(route('app.billing'))->assertSeeText('There has been no charge yet.');

        $this->account->forceFill(['subscription_status' => 'active', 'subscription_cancel_at' => '2027-05-12 09:00:00'])->save();
        $this->english(route('app.billing'))->assertSeeText('there will be no more charges')->assertSeeText('Continue ftdsk+');

        $this->account->forceFill(['subscription_status' => 'trialing'])->save();
        $this->english(route('app.billing'))->assertSeeText('nothing was charged and nothing will be');

        $this->account->forceFill(['subscription_status' => 'incomplete', 'payment_disputed_at' => Carbon::now()])->save();
        $this->english(route('app.billing'))->assertSeeText('The payment is not finished yet.')->assertSeeText('A dispute about your payment');
    }

    public function test_the_payment_letter_goes_out_in_the_language_of_the_account(): void
    {
        Mail::fake();
        $this->subscribe();

        (new SendBillingNotice((string) $this->account->id, 'payment_failed'))->handle(app(Renewal::class));

        Mail::assertSent(BillingNotice::class, fn (BillingNotice $mail): bool => $mail->locale === 'en');
    }

    public function test_a_signed_in_photographer_reads_the_terms_in_the_language_of_the_account(): void
    {
        $paths = ['/salygos', '/salygos/duomenu-tvarkymas', '/privatumas', '/subtvarkytojai'];

        foreach ($paths as $path) {
            $this->asDevice($this->device)->withHeader('Accept-Language', 'lt')->get($path)->assertOk()->assertSee('<html lang="en"', false);
        }

        $this->assertSame('lt', app()->getLocale(), 'The language of one request must not leak into the next.');

        // Kalba nenurodyta – kaip kabinete, numatytoji, nors naršyklė angliška.
        $this->account->forceFill(['locale' => null])->save();
        foreach ($paths as $path) {
            $this->asDevice($this->device)->withHeader('Accept-Language', 'en')->get($path)->assertOk()->assertSee('<html lang="lt"', false);
        }

        // Atjungtas įrenginys – svečias.
        $this->asDevice('no-such-token')->withHeader('Accept-Language', 'en')->get('/salygos')->assertOk()->assertSee('<html lang="en"', false);
        $this->assertSame('lt', app()->getLocale());
    }

    public function test_the_yearly_reminder_names_the_amount_in_the_language_of_the_account(): void
    {
        $this->subscribe();
        $this->account->forceFill(['subscription_interval' => 'year'])->save();

        $this->gateway->details['sub_1'] = new SubscriptionDetails(null, null, null, null, 15900);
        $this->assertRenewalSays('€159 will be charged to your card');

        $this->gateway->details['sub_1'] = new SubscriptionDetails;
        $this->assertRenewalSays('€199 will be charged to your card');

        // Suplanuota kita metinė kaina – laiške ji, ne dabartinė.
        $this->gateway->details['sub_1'] = new SubscriptionDetails(null, null, 'price_y', Carbon::parse('2027-05-12', 'UTC')->getTimestamp(), 15900, 24900);
        $this->assertRenewalSays('€249 will be charged to your card');

        // Stripe neatsako: pirmi bandymai kartojami, paskutinis siunčia sąrašo kainą.
        $this->gateway->fails = true;
        Mail::fake();
        try {
            $this->renewalLetter();
            $this->fail('The first attempt must be repeated.');
        } catch (PaymentGatewayFailed) {
            Mail::assertNothingSent();
        }
        $this->assertRenewalSays('€199 will be charged to your card', attempt: 3);
        $this->gateway->fails = false;
        $this->gateway->details['sub_1'] = new SubscriptionDetails;

        $this->account->forceFill(['subscription_status' => 'trialing'])->save();
        $this->assertRenewalSays('€199 will be charged to your card');

        $this->account->forceFill(['locale' => null])->save();
        $this->assertRenewalSays("Pratęsiant nuo kortelės bus nuskaičiuota 199\u{a0}€.");

        // Suplanuotas perėjimas prie mėnesio: metinio nuskaitymo nebus, tad ir priminimo apie jį.
        $this->gateway->details['sub_1'] = new SubscriptionDetails(null, null, 'price_m', Carbon::parse('2027-05-12', 'UTC')->getTimestamp());
        Mail::fake();
        $this->renewalLetter();
        Mail::assertNothingSent();
    }

    public function test_a_renewal_that_comes_back_after_the_reminder_day_is_announced_at_once(): void
    {
        $this->subscribe();
        $manager = app(SubscriptionManager::class);
        $sent = function (string $interval, string $until, callable $action): int {
            Queue::fake();
            $this->account->forceFill(['subscription_interval' => $interval, 'plan_until' => $until, 'subscription_cancel_at' => null])->save();
            $action();

            return Queue::pushed(SendBillingNotice::class, fn (SendBillingNotice $job): bool => $job->kind === 'renewal')->count();
        };
        $revert = fn () => $manager->revertIntervalChange($this->account);
        $resume = function () use ($manager): void {
            $this->account->forceFill(['subscription_cancel_at' => $this->account->plan_until])->save();
            $manager->resume($this->account);
        };

        foreach ([$revert, $resume] as $action) {
            $this->assertSame(1, $sent('year', '2027-05-02 23:59:59', $action), '20 days left');
            $this->assertSame(1, $sent('year', '2027-05-12 23:59:59', $action), 'the reminder day itself');
            $this->assertSame(0, $sent('year', '2027-05-13 23:59:59', $action), 'the usual reminder is still ahead');
            $this->assertSame(0, $sent('month', '2027-05-02 23:59:59', $action), 'monthly');
        }
    }

    private function renewalLetter(int $attempt = 1): void
    {
        $job = (new SendBillingNotice((string) $this->account->id, 'renewal'))->withFakeQueueInteractions();
        $job->job->attempts = $attempt;
        $job->handle(app(Renewal::class));
    }

    private function assertRenewalSays(string $text, int $attempt = 1): void
    {
        Mail::fake();
        $this->renewalLetter($attempt);
        Mail::assertSent(BillingNotice::class, function (BillingNotice $mail) use ($text): bool {
            $mail->assertSeeInText($text);

            return true;
        });
    }

    public function test_the_english_terms_name_the_buttons_exactly_as_the_account_does(): void
    {
        foreach (['lt', 'en'] as $locale) {
            $terms = (string) json_encode(trans('legal.tos', [], $locale), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            foreach (['cancel', 'withdraw'] as $button) {
                $this->assertStringContainsString((string) trans('billing.sub.'.$button, [], $locale), $terms, $locale.' '.$button);
            }
        }

        // Mygtukus mini ir laiškas bei lango tekstas.
        $this->assertStringContainsString((string) trans('billing.sub.cancel', [], 'en'), (string) trans('billing.mail.renewal.how', [], 'en'));
        $this->assertStringContainsString((string) trans('billing.title', [], 'en'), (string) trans('billing.window.opens_at', [], 'en'));
    }

    public function test_no_text_was_left_as_in_lithuanian(): void
    {
        $lt = Arr::dot((array) trans('billing', [], 'lt'));
        $en = Arr::dot((array) trans('billing', [], 'en'));

        $this->assertSame([], array_keys(array_intersect_assoc($lt, $en)));
        $this->assertSame([], $this->lithuanianLeftovers(implode(' ', $en)));
    }

    private function subscribe(): void
    {
        $this->account->forceFill([
            'plan' => Plan::Plus, 'plan_until' => '2027-05-12 09:00:00',
            'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1',
            'subscription_interval' => 'month', 'subscription_status' => 'active',
        ])->save();
    }

    /** @return TestResponse<Response> */
    private function english(string $url): TestResponse
    {
        $response = $this->asDevice($this->device)->get($url)->assertOk()->assertSee('<html lang="en"', false);
        $content = (string) $response->getContent();

        $this->assertSame([], $this->lithuanianLeftovers($content));
        $this->assertDoesNotMatchRegularExpression('/\b(billing|withdrawal|invoice)\.[a-z_]+\.[a-z_.]+\b/', strip_tags($content), 'A raw translation key is shown.');

        return $response;
    }
}
