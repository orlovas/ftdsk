<?php

namespace App\Console\Commands;

use App\Enums\LoggedAction;
use App\Models\Admin;
use App\Services\ActionLog;
use Illuminate\Console\Command;

/**
 * Išjungia administratorių (D-201). Įrašas netrinamas. Atvirų sesijų nutraukimas ateis su prisijungimu (A1):
 * kol jo nėra, administratorių sesijų dar nėra.
 */
class AdminDisable extends Command
{
    protected $signature = 'ftdsk:admin-disable {email : administratoriaus el. paštas}';

    protected $description = 'Išjungia administratorių (įrašas lieka)';

    public function handle(ActionLog $log): int
    {
        $admin = Admin::findByEmail((string) $this->argument('email'));

        if ($admin === null) {
            $this->error('no admin with this email');

            return self::FAILURE;
        }

        if ($admin->disabled_at !== null) {
            $this->line("already disabled since {$admin->disabled_at->toIso8601String()}");

            return self::SUCCESS;
        }

        $admin->disabled_at = now();
        $admin->save();
        $log->cli(LoggedAction::AdminDisabled, $admin);

        $this->info("admin disabled: {$admin->email}");

        return self::SUCCESS;
    }
}
