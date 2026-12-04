<?php

namespace App\Console\Commands;

use App\Services\AdminTotp;

/**
 * Vienas TOTP paslapties rodymo tekstas komandoms ftdsk:admin-create ir ftdsk:admin-reset-totp.
 * Paslaptis išvedama tik į terminalą, į žurnalą nerašoma; atsarginių kodų nėra (D-202).
 */
trait PrintsTotpSecret
{
    private function printTotpSecretOnce(AdminTotp $totp, string $secret, string $email): void
    {
        $this->newLine();
        $this->line('TOTP secret (shown once, save it in your password manager): '.$secret);
        $this->line('authenticator app link: '.$totp->provisioningUri($secret, $email));
        $this->newLine();
        $this->warn('There are no backup codes. If the phone is lost: php artisan ftdsk:admin-reset-totp '.$email);
    }
}
