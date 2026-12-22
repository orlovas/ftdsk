<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->loginAsAdmin(ip: '10.0.4.1')->assertSessionHasErrors('email');
        $this->assertGuest('admin');

        $this->loginAsAdmin(ip: '10.0.4.2')->assertRedirect('/admin');
        $this->assertAuthenticated('admin');
    }

    public function test_addresses_of_one_ipv6_64_share_the_lock_and_another_64_does_not(): void
    {
        $this->lockFrom('2001:db8:1:1::1', '2001:db8:1:1::2');

        $this->loginAsAdmin(ip: '2001:db8:1:1::3')->assertSessionHasErrors('email');
        $this->assertGuest('admin');

        $this->loginAsAdmin(ip: '2001:db8:1:2::1')->assertRedirect('/admin');
    }

    private function lockFrom(string $first, string $second): void
    {
        foreach ([$first, $second] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post('/admin/login', ['email' => self::ADMIN_EMAIL, 'password' => 'wrong password!', 'code' => '000000'])
                ->assertSessionHasErrors('email');
        }
    }
}
