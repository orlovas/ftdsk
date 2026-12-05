<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Services\AdminTotp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

/**
 * Administratoriaus sukūrimas ir prisijungimas testuose – taip pat, kaip AdminLoginTest
 * (brifo 11 taisyklė): įrašas su žinomu slaptažodžiu, POST į /admin/login.
 */
trait CreatesAdmins
{
    private const ADMIN_EMAIL = 'owner@example.lt';

    private const ADMIN_PASSWORD = 'correct horse battery';

    private function createAdmin(string $email = self::ADMIN_EMAIL, ?string $totpSecret = null): Admin
    {
        $admin = new Admin;
        $admin->email = $email;
        $admin->password_hash = Hash::make(self::ADMIN_PASSWORD);
        $admin->totp_secret = $totpSecret ?? (new AdminTotp)->newSecret();
        $admin->role = AdminRole::Owner;
        $admin->save();

        return $admin;
    }

    private function loginAsAdmin(string $email = self::ADMIN_EMAIL): TestResponse
    {
        return $this->from('/admin/login')
            ->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->post('/admin/login', ['email' => $email, 'password' => self::ADMIN_PASSWORD]);
    }
}
