<?php

namespace App\Console\Commands;

use App\Enums\AdminRole;
use App\Enums\LoggedAction;
use App\Models\Account;
use App\Models\Admin;
use App\Services\ActionLog;
use App\Services\AdminTotp;
use App\Support\CommonPasswords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Vienintelis būdas sukurti administratorių (D-201): sąsajoje registracijos ir administratorių valdymo nėra.
 * Slaptažodis įvedamas paslėptai, TOTP paslaptis parodoma vieną kartą.
 */
class AdminCreate extends Command
{
    use PrintsTotpSecret;

    protected $signature = 'ftdsk:admin-create
        {email : administratoriaus el. paštas}
        {--role=owner : owner arba support}';

    protected $description = 'Sukuria administratorių ir vieną kartą parodo TOTP paslaptį';

    public function handle(AdminTotp $totp, ActionLog $log): int
    {
        $email = Account::normalizeEmail($this->argument('email'));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email:rfc', 'max:255']])->fails()) {
            $this->error('not a valid email address');

            return self::FAILURE;
        }

        $role = AdminRole::tryFrom((string) $this->option('role'));

        if ($role === null) {
            $this->error('unknown role, use owner or support');

            return self::FAILURE;
        }

        if (Admin::findByEmail($email) !== null) {
            $this->error('an admin with this email already exists');

            return self::FAILURE;
        }

        $password = $this->askPassword();

        if ($password === null) {
            return self::FAILURE;
        }

        $secret = $totp->newSecret();

        $admin = new Admin;
        $admin->email = $email;
        // Įprastas Laravel Hash: config/hashing.php nekeičiamas, nuo jo priklauso albumų slaptažodžiai (D-202).
        $admin->password_hash = Hash::make($password);
        $admin->totp_secret = $secret;
        $admin->role = $role;
        $admin->save();
        $log->cli(LoggedAction::AdminCreated, $admin, ['role' => $role->value]);

        $this->info("admin created: {$admin->email} ({$role->value})");
        $this->printTotpSecretOnce($totp, $secret, $admin->email);

        return self::SUCCESS;
    }

    private function askPassword(): ?string
    {
        $min = (int) config('ftdsk.admin.min_password_length');
        $password = (string) $this->secret('password');

        if (mb_strlen($password) < $min) {
            $this->error("the password must be at least {$min} characters");

            return null;
        }

        if (CommonPasswords::contains($password)) {
            $this->error('this password is too common, choose another');

            return null;
        }

        if ((string) $this->secret('password again') !== $password) {
            $this->error('the passwords do not match, nothing created');

            return null;
        }

        return $password;
    }
}
