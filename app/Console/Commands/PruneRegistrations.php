<?php

namespace App\Console\Commands;

use App\Alerts\RegistrationAlerts;
use App\Services\RegistrationPruner;
use App\Services\RegistrationStats;
use Illuminate\Console\Command;

/**
 * Naktį ištrina nepatvirtintas registracijas, senesnes nei register.unverified_days (D-316, G3), ir praneša operatoriui
 * skaičius. Paleidžia tvarkaraštis; neišsiųstas perspėjimas valymo neatšaukia.
 */
class PruneRegistrations extends Command
{
    protected $signature = 'ftdsk:prune-registrations';

    protected $description = 'Ištrina nepatvirtintas registracijas ir praneša skaičius';

    public function handle(RegistrationPruner $pruner, RegistrationStats $stats, RegistrationAlerts $alerts): int
    {
        $result = $pruner->prune();
        $registered = $stats->lastDay();

        $this->line('registered in 24 h: '.$registered.', deleted: '.$result['deleted'].', kept: '.$result['kept']);

        $alerts->daily($registered, $result['deleted'], $result['kept']);

        return self::SUCCESS;
    }
}
