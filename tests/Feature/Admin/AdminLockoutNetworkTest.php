<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Tests\TestCase;

/**
 * Administratoriaus prisijungimo užraktas laikomas porai „tinklas + el. paštas“.
 */
class AdminLockoutNetworkTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ftdsk.admin.lockout_after_failures' => 2]);
        $this->createAdmin();
    }

    public function test_a_lock_from_one_network_does_not_stop_a_login_from_another(): void
    {
        $this->lockFrom('10.0.4.1', '10.0.4.1');

        $this->login('10.0.4.1')->assertSessionHasErrors('email');
        $this->assertGuest('admin');

        $this->login('10.0.4.2')->assertRedirect('/admin');
        $this->assertAuthenticated('admin');
    }

    public function test_addresses_of_one_ipv6_64_share_the_lock_and_another_64_does_not(): void
    {
        $this->lockFrom('2001:db8:1:1::1', '2001:db8:1:1::2');

        $this->login('2001:db8:1:1::3')->assertSessionHasErrors('email');
        $this->assertGuest('admin');

        $this->login('2001:db8:1:2::1')->assertRedirect('/admin');
    }

    private function lockFrom(string $first, string $second): void
    {
        foreach ([$first, $second] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/admin/login', ['email' => self::ADMIN_EMAIL, 'password' => 'wrong password!', 'code' => '000000'])
                ->assertSessionHasErrors('email');
        }
    }

    private function login(string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/admin/login', [
            'email' => self::ADMIN_EMAIL,
            'password' => self::ADMIN_PASSWORD,
            'code' => TOTP::createFromSecret(self::ADMIN_TOTP_SECRET, new NativeClock)->at(now()->getTimestamp()),
        ]);
    }
}
