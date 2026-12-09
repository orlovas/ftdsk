<?php

namespace Tests\Feature\Support;

use App\Support\LimitWait;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * T3: LimitWait suapvalina likusį laiką į viršų iki minučių ir niekada negrąžina 0.
 */
class LimitWaitTest extends TestCase
{
    public function test_minutes_returns_at_least_one_and_rounds_up(): void
    {
        $key = 'limit-wait-test';
        RateLimiter::clear($key);

        $this->assertSame(1, LimitWait::minutes($key));

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));

        try {
            RateLimiter::hit($key, 1);
            $this->assertSame(1, LimitWait::minutes($key));

            RateLimiter::clear($key);
            RateLimiter::hit($key, 60);
            $this->assertSame(1, LimitWait::minutes($key));

            RateLimiter::clear($key);
            RateLimiter::hit($key, 61);
            $this->assertSame(2, LimitWait::minutes($key));
        } finally {
            Carbon::setTestNow();
            RateLimiter::clear($key);
        }
    }
}
