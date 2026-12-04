<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Services\AdminTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminCommandsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse battery';

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function test_create_stores_a_hashed_password_and_an_encrypted_secret_and_shows_the_secret_once(): void
    {
        $this->useFixedSecret();

        $this->artisan('ftdsk:admin-create', ['email' => '  Owner@Example.LT '])
            ->expectsQuestion('password', self::PASSWORD)
            ->expectsQuestion('password again', self::PASSWORD)
            ->expectsOutputToContain('TOTP secret (shown once, save it in your password manager): '.self::SECRET)
            ->expectsOutputToContain('otpauth://totp/')
            ->assertSuccessful();

        $admin = Admin::query()->sole();

        $this->assertSame('owner@example.lt', $admin->email);
        $this->assertSame(AdminRole::Owner, $admin->role);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password_hash));
        $this->assertSame(self::SECRET, $admin->totp_secret);
        $this->assertNull($admin->totp_last_step);
        $this->assertNull($admin->disabled_at);

        // Duomenų bazėje nėra nei slaptažodžio, nei paslapties atviru tekstu.
        $raw = DB::table('admins')->sole();
        $this->assertStringNotContainsString(self::SECRET, $raw->totp_secret);
        $this->assertStringNotContainsString(self::PASSWORD, $raw->password_hash);
        $this->assertArrayNotHasKey('totp_secret', $admin->toArray());
        $this->assertArrayNotHasKey('password_hash', $admin->toArray());
    }

    public function test_create_accepts_the_support_role(): void
    {
        $this->artisan('ftdsk:admin-create', ['email' => 'help@example.lt', '--role' => 'support'])
            ->expectsQuestion('password', self::PASSWORD)
            ->expectsQuestion('password again', self::PASSWORD)
            ->assertSuccessful();

        $this->assertSame(AdminRole::Support, Admin::query()->sole()->role);
    }

    public function test_a_real_secret_is_base32_and_the_link_names_ftdsk_and_the_admin(): void
    {
        $totp = new AdminTotp;
        $secret = $totp->newSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32,}$/', $secret);
        $this->assertNotSame($secret, $totp->newSecret());

        $uri = $totp->provisioningUri($secret, 'owner@example.lt');

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString('secret='.$secret, $uri);
        $this->assertStringContainsString('issuer=ftdsk', $uri);
        $this->assertStringContainsString('owner%40example.lt', $uri);
    }

    public function test_create_refuses_a_password_that_is_too_short(): void
    {
        $this->artisan('ftdsk:admin-create', ['email' => 'owner@example.lt'])
            ->expectsQuestion('password', 'short')
            ->expectsOutputToContain('at least 12 characters')
            ->assertFailed();

        $this->assertSame(0, Admin::query()->count());
    }

    public function test_create_refuses_when_the_passwords_differ(): void
    {
        $this->artisan('ftdsk:admin-create', ['email' => 'owner@example.lt'])
            ->expectsQuestion('password', self::PASSWORD)
            ->expectsQuestion('password again', self::PASSWORD.'!')
            ->expectsOutputToContain('do not match')
            ->assertFailed();

        $this->assertSame(0, Admin::query()->count());
    }

    public function test_create_refuses_an_unknown_role_an_invalid_email_and_a_duplicate(): void
    {
        $this->artisan('ftdsk:admin-create', ['email' => 'owner@example.lt', '--role' => 'root'])
            ->expectsOutputToContain('unknown role')
            ->assertFailed();

        $this->artisan('ftdsk:admin-create', ['email' => 'not-an-email'])
            ->expectsOutputToContain('not a valid email')
            ->assertFailed();

        $this->createAdmin('owner@example.lt');

        $this->artisan('ftdsk:admin-create', ['email' => 'OWNER@example.lt'])
            ->expectsOutputToContain('already exists')
            ->assertFailed();

        $this->assertSame(1, Admin::query()->count());
    }

    public function test_disable_marks_the_admin_and_keeps_the_row(): void
    {
        $this->createAdmin('owner@example.lt');

        $this->artisan('ftdsk:admin-disable', ['email' => 'Owner@example.lt'])->assertSuccessful();

        $admin = Admin::query()->sole();
        $this->assertNotNull($admin->disabled_at);

        $this->artisan('ftdsk:admin-disable', ['email' => 'owner@example.lt'])
            ->expectsOutputToContain('already disabled')
            ->assertSuccessful();

        $this->artisan('ftdsk:admin-disable', ['email' => 'nobody@example.lt'])
            ->expectsOutputToContain('no admin')
            ->assertFailed();
    }

    public function test_reset_totp_replaces_the_secret_and_forgets_the_last_step(): void
    {
        $admin = $this->createAdmin('owner@example.lt');
        $admin->totp_last_step = 12345;
        $admin->save();

        $this->useFixedSecret();

        $this->artisan('ftdsk:admin-reset-totp', ['email' => 'owner@example.lt'])
            ->expectsOutputToContain('TOTP secret (shown once, save it in your password manager): '.self::SECRET)
            ->assertSuccessful();

        $admin->refresh();
        $this->assertSame(self::SECRET, $admin->totp_secret);
        $this->assertNull($admin->totp_last_step);

        $this->artisan('ftdsk:admin-reset-totp', ['email' => 'nobody@example.lt'])
            ->expectsOutputToContain('no admin')
            ->assertFailed();
    }

    private function useFixedSecret(): void
    {
        $this->app->instance(AdminTotp::class, new class extends AdminTotp
        {
            public function newSecret(): string
            {
                return 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
            }
        });
    }

    private function createAdmin(string $email): Admin
    {
        $admin = new Admin;
        $admin->email = $email;
        $admin->password_hash = Hash::make(self::PASSWORD);
        $admin->totp_secret = (new AdminTotp)->newSecret();
        $admin->role = AdminRole::Owner;
        $admin->save();

        return $admin;
    }
}
