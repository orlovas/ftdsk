<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pakvietimo ir prisijungimo nuorodos puslapiai riboja užklausas iš vieno IP; jų skaitiklis atskiras nuo mygtuko.
 */
class TokenPageThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_token_pages_allow_thirty_requests_a_minute(): void
    {
        foreach (range(1, 15) as $i) {
            $this->assertNotSame(429, $this->get('/invite/no-such-token')->getStatusCode());
            $this->assertNotSame(429, $this->get('/login/no-such-token')->getStatusCode());
        }

        $this->get('/invite/no-such-token')->assertTooManyRequests();
        $this->get('/login/no-such-token')->assertTooManyRequests();
        // Mygtuko riba – atskira: išnaudoti puslapio bandymai jos neliečia.
        $this->assertNotSame(429, $this->post('/invite/no-such-token')->getStatusCode());

        $this->travel(61)->seconds();
        $this->assertNotSame(429, $this->get('/invite/no-such-token')->getStatusCode());
    }
}
