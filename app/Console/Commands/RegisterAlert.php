<?php

namespace App\Console\Commands;

use App\Alerts\RegistrationAlerts;
use App\Services\RegistrationStats;
use Illuminate\Console\Command;

/**
 * Kas valandą palygina per 24 val. sukurtų registracijų skaičių su riba register.alert_threshold (D-347) ir, jei riba
 * viršyta, kartą per parą perspėja operatorių. Tai tik signalas, ne užraktas: registracijų iš vieno tinklo ribą taiko maršruto throttle:register (D-415).
 */
class RegisterAlert extends Command
{
    protected $signature = 'ftdsk:register-alert';

    protected $description = 'Perspėja operatorių, jei per 24 val. registracijų daugiau nei riba (kartą per parą)';

    public function handle(RegistrationStats $stats, RegistrationAlerts $alerts): int
    {
        $registered = $stats->lastDay();
        $threshold = (int) config('ftdsk.register.alert_threshold');

        $sent = $alerts->spike($registered, $threshold);

        $this->line('registered in 24 h: '.$registered.', threshold: '.$threshold.', alert: '.($sent ? 'sent' : 'none'));

        return self::SUCCESS;
    }
}
