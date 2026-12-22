<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;

/**
 * Administratoriaus sukūrimas ir prisijungimas testuose – taip pat, kaip AdminLoginTest
 * (brifo 11 taisyklė): įrašas su žinomu slaptažodžiu ir TOTP paslaptimi, POST į /admin/login su kodu.
 * Kodas tinka dabartiniam žingsniui; jei žingsnis pasikeičia tarp sukūrimo ir patikros, serveris priima ir ankstesnį.
 */
trait CreatesAdmins
{
    private const ADMIN_EMAIL = 'owner@example.lt';

    private const ADMIN_PASSWORD = 'correct horse battery';

    private const ADMIN_TOTP_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private function createAdmin(string $email = self::ADMIN_EMAIL, ?string $totpSecret = null): Admin
    {
        $admin = new Admin;
        $admin->email = $email;
        $admin->password_hash = Hash::make(self::ADMIN_PASSWORD);
        $admin->totp_secret = $totpSecret ?? self::ADMIN_TOTP_SECRET;
        $admin->role = AdminRole::Owner;
        $admin->save();

        return $admin;
    }

    private function loginAsAdmin(string $email = self::ADMIN_EMAIL, string $ip = '10.9.9.9'): TestResponse
    {
        return $this->from('/admin/login')
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/admin/login', [
                'email' => $email,
                'password' => self::ADMIN_PASSWORD,
                'code' => TOTP::createFromSecret((string) Admin::findByEmail($email)?->totp_secret, new NativeClock)
                    ->at(now()->getTimestamp()),
            ]);
    }
}
