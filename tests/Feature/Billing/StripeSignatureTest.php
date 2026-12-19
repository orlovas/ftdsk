<?php

namespace Tests\Feature\Billing;

use App\Support\StripeSignature;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Stripe-Signature tikrinimas pagal Stripe dokumentaciją (rankinis būdas): HMAC-SHA256 nuo „t.žalias kūnas“, tinka bent
 * vienas v1, v0 ir derinimo įrašai nepaisomi, laiko riba abiem kryptimis. Laikas sustabdytas.
 */
class StripeSignatureTest extends TestCase
{
    private const string SECRET = 'whsec_test_only_not_a_real_secret';

    private const string PAYLOAD = '{"id":"evt_1","object":"event","type":"invoice.paid"}';

    private int $now;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-03-01 12:00:00');
        $this->now = Carbon::now()->getTimestamp();
        config(['ftdsk.billing.webhook_tolerance_seconds' => 300]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_valid_signature_is_accepted(): void
    {
        $header = 't='.$this->now.',v1='.$this->sign($this->now, self::PAYLOAD, self::SECRET);

        $this->assertTrue(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));
    }

    public function test_debug_entries_v0_and_any_order_are_ignored(): void
    {
        $header = implode(',', [
            'payload=a25aefc6',
            'v0='.$this->sign($this->now, self::PAYLOAD, 'other'),
            'v1='.$this->sign($this->now, self::PAYLOAD, self::SECRET),
            'secret=whsec_****',
            't='.$this->now,
            'destination=we_123',
        ]);

        $this->assertTrue(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));
    }

    public function test_one_matching_v1_among_several_is_enough(): void
    {
        $header = 't='.$this->now.',v1='.$this->sign($this->now, self::PAYLOAD, 'rolled-old').',v1='.$this->sign($this->now, self::PAYLOAD, self::SECRET);

        $this->assertTrue(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));
    }

    public function test_a_wrong_secret_is_rejected(): void
    {
        $header = 't='.$this->now.',v1='.$this->sign($this->now, self::PAYLOAD, 'someone-else');

        $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));
    }

    public function test_a_changed_body_is_rejected_even_if_it_is_the_same_json(): void
    {
        $header = 't='.$this->now.',v1='.$this->sign($this->now, self::PAYLOAD, self::SECRET);
        $reformatted = '{"id": "evt_1", "object": "event", "type": "invoice.paid"}';

        $this->assertFalse(StripeSignature::verify($reformatted, $header, self::SECRET));
    }

    public function test_only_a_v0_signature_is_rejected(): void
    {
        $header = 't='.$this->now.',v0='.$this->sign($this->now, self::PAYLOAD, self::SECRET);

        $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));
    }

    public function test_the_timestamp_must_be_within_the_tolerance_both_ways(): void
    {
        foreach ([-300 => true, 300 => true, -301 => false, 301 => false] as $shift => $accepted) {
            $t = $this->now + $shift;
            $header = 't='.$t.',v1='.$this->sign($t, self::PAYLOAD, self::SECRET);

            $this->assertSame($accepted, StripeSignature::verify(self::PAYLOAD, $header, self::SECRET), "shift {$shift}");
        }
    }

    public function test_the_tolerance_follows_the_config(): void
    {
        config(['ftdsk.billing.webhook_tolerance_seconds' => 60]);
        $t = $this->now - 61;
        $header = 't='.$t.',v1='.$this->sign($t, self::PAYLOAD, self::SECRET);

        $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));
    }

    public function test_broken_headers_are_rejected(): void
    {
        $v1 = $this->sign($this->now, self::PAYLOAD, self::SECRET);

        foreach (['', 'garbage', 'v1='.$v1, 't='.$this->now, 't=abc,v1='.$v1, 't=,v1='.$v1, 't='.$this->now.',v1='] as $header) {
            $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET), "header: {$header}");
        }
    }

    public function test_two_timestamps_are_rejected_even_if_one_signature_matches(): void
    {
        $old = $this->now - 3600;
        $header = 't='.$old.',v1='.$this->sign($old, self::PAYLOAD, self::SECRET).',t='.$this->now;

        $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));

        $header = 't='.$this->now.',t='.$this->now.',v1='.$this->sign($this->now, self::PAYLOAD, self::SECRET);

        $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET));
    }

    public function test_odd_timestamps_are_rejected(): void
    {
        foreach (['99999999999999999999', '+'.$this->now, '-'.$this->now, $this->now.'.0', ' '] as $t) {
            $header = 't='.$t.',v1='.$this->sign($this->now, self::PAYLOAD, self::SECRET);

            $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, self::SECRET), "t: {$t}");
        }
    }

    public function test_spaces_around_entries_are_allowed_but_the_signature_is_compared_exactly(): void
    {
        $v1 = $this->sign($this->now, self::PAYLOAD, self::SECRET);

        $this->assertTrue(StripeSignature::verify(self::PAYLOAD, ' t='.$this->now.' , v1='.$v1.' ', self::SECRET));
        $this->assertFalse(StripeSignature::verify(self::PAYLOAD, 't='.$this->now.',v1='.strtoupper($v1), self::SECRET));
    }

    public function test_an_empty_secret_never_accepts(): void
    {
        $header = 't='.$this->now.',v1='.$this->sign($this->now, self::PAYLOAD, '');

        $this->assertFalse(StripeSignature::verify(self::PAYLOAD, $header, ''));
    }

    private function sign(int $timestamp, string $payload, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }
}
