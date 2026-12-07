<?php

namespace App\Alerts;

use App\Enums\LoggedAction;
use App\Models\Admin;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Perspėjimai apie administratoriaus prisijungimus ir netikusius veiksmų patvirtinimo kodus (D-206, D-203). Žinutėse tik
 * veiksmo tipas, administratoriaus id ir skaičiai: jokio el. pašto, IP ar vardų (žinutė eina į Telegram).
 *
 * Kiekvienas sėkmingas prisijungimas – viena žinutė. Nesėkmės – serija, kaip SecondCopyMonitor epizodas: pirmoji nesėkmė
 * po tylos siunčia žinutę, kitos tik skaičiuojamos, o kol serija tęsiasi, primenama ne dažniau kaip kas
 * alerts.admin_login.reminder_every_minutes. Serija baigiasi, kai quiet_minutes nebuvo nesėkmių (talpyklos įrašo
 * galiojimas). Skaičiuojami tik bandymai, kurie pateko į action_log (ribų atmesti – ne).
 *
 * Neišsiųsta žinutė prisijungimo nestabdo (prisijungimas svarbesnis už perspėjimą): priežastis rašoma į žurnalą, o kitas
 * bandymas siųsti – ne anksčiau kaip po retry_after_seconds, kad neveikiantis Telegram nestabdytų kiekvienos užklausos.
 * Lygiagrečios užklausos būseną gali perrašyti: skaičius apytikslis, retkarčiais gali ateiti dviguba žinutė.
 */
final class AdminLoginAlerts
{
    private const EPISODE = 'alerts:admin-login-failures';

    private const STEP_UP_EPISODE = 'alerts:admin-step-up-failures';

    private const NOT_DELIVERED = 'Admin login alert not delivered.';

    /**
     * Kanalas imamas tik siunčiant (AlertSender): blogai sukonfigūruotas kanalas neturi sulaužyti prisijungimo.
     */
    public function __construct(private readonly AlertSender $sender) {}

    public function succeeded(Admin $admin): void
    {
        $this->sender->send('ftdsk admin: login, admin '.$admin->getKey().'.', self::NOT_DELIVERED);
    }

    public function failed(): void
    {
        $this->failure(self::EPISODE, 'failed admin login attempt(s)', LoggedAction::LoginFailed);
    }

    /**
     * Netikęs rašymo veiksmo patvirtinimo kodas (D-203): prisijungęs administratorius (ar kas nors su jo sesija) spėja
     * kodą. Atskira serija, bet ta pati tvarka ir tie patys alerts.admin_login skaičiai.
     */
    public function stepUpFailed(): void
    {
        $this->failure(self::STEP_UP_EPISODE, 'failed admin action code(s)', LoggedAction::StepUpFailed);
    }

    /**
     * @param  string  $what  kas skaičiuojama žinutėje (daugiskaita su „(s)“)
     * @param  LoggedAction  $logged  action_log veiksmas, kur matyti kiekvienas bandymas
     */
    private function failure(string $episode, string $what, LoggedAction $logged): void
    {
        $now = CarbonImmutable::now();
        $fresh = ['since' => $now->toIso8601String(), 'count' => 0, 'last_sent' => null, 'last_attempt' => null];
        $quietSeconds = 60 * (int) config('ftdsk.alerts.admin_login.quiet_minutes');

        // add() – tik viena iš lygiagrečių užklausų pradeda seriją.
        Cache::add($episode, $fresh, $quietSeconds);
        $state = Cache::get($episode);
        $state = is_array($state) ? $state + $fresh : $fresh;
        $state['count'] = (int) $state['count'] + 1;

        $lastSent = is_string($state['last_sent']) ? CarbonImmutable::parse($state['last_sent']) : null;
        $lastAttempt = is_string($state['last_attempt']) ? CarbonImmutable::parse($state['last_attempt']) : null;
        $due = $lastSent === null
            ? $lastAttempt === null || $lastAttempt->addSeconds((int) config('ftdsk.alerts.admin_login.retry_after_seconds'))->lessThanOrEqualTo($now)
            : $lastSent->addMinutes((int) config('ftdsk.alerts.admin_login.reminder_every_minutes'))->lessThanOrEqualTo($now);

        if ($due) {
            $state['last_attempt'] = $now->toIso8601String();
            $since = CarbonImmutable::parse((string) $state['since'])->format('Y-m-d H:i T');
            // Pradžios žinutė (su skaičiumi, jei pirmą kartą išsiųsti nepavyko), kol ji neišsiųsta; paskui – priminimai.
            $message = $lastSent === null
                ? $this->startMessage((int) $state['count'], $since, $what, $logged)
                : 'ftdsk admin REMINDER: '.$state['count'].' '.$what.' since '.$since.', still going on.';

            if ($this->sender->send($message, self::NOT_DELIVERED)) {
                $state['last_sent'] = $now->toIso8601String();
            }
        }

        Cache::put($episode, $state, $quietSeconds);
    }

    private function startMessage(int $count, string $since, string $what, LoggedAction $logged): string
    {
        return 'ftdsk admin ALERT: '.$count.' '.$what.' since '.$since.'.'."\n"
            .'Further failures are not reported one by one until there have been none for '.(int) config('ftdsk.alerts.admin_login.quiet_minutes').' min;'
            .' a reminder with the count comes every '.(int) config('ftdsk.alerts.admin_login.reminder_every_minutes').' min while they go on.'."\n"
            .'Every attempt is in the action log ('.$logged->value.').';
    }
}
