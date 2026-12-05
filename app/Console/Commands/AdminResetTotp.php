<?php

namespace App\Console\Commands;

use App\Enums\LoggedAction;
use App\Models\Admin;
use App\Services\ActionLog;
use App\Services\AdminTotp;
use Illuminate\Console\Command;

/**
 * Nauja TOTP paslaptis, kai prarastas telefonas (D-202: atsarginių kodų nėra). Senoji paslaptis iškart nebegalioja.
 */
class AdminResetTotp extends Command
{
    use PrintsTotpSecret;

    protected $signature = 'ftdsk:admin-reset-totp {email : administratoriaus el. paštas}';

    protected $description = 'Sukuria naują administratoriaus TOTP paslaptį ir vieną kartą ją parodo';

    public function handle(AdminTotp $totp, ActionLog $log): int
    {
        $admin = Admin::findByEmail((string) $this->argument('email'));

        if ($admin === null) {
            $this->error('no admin with this email');

            return self::FAILURE;
        }

        $secret = $totp->newSecret();

        $admin->totp_secret = $secret;
        // Žingsnių skaitiklis priklausė senai paslapčiai.
        $admin->totp_last_step = null;
        $admin->save();
        $log->cli(LoggedAction::AdminTotpReset, $admin);

        $this->info("new TOTP secret for {$admin->email}, the old one no longer works");
        $this->printTotpSecretOnce($totp, $secret, $admin->email);

        return self::SUCCESS;
    }
}
