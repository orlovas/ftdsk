<?php

namespace App\Alerts;

use App\Models\Admin;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Perspėjimai apie administratoriaus prisijungimus (D-206). Žinutėse tik veiksmo tipas, administratoriaus id ir skaičiai:
 * jokio el. pašto, IP ar vardų (žinutė eina į Telegram).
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

    /**
     * Kanalas imamas tik siunčiant, kaip SecondCopyMonitor: blogai sukonfigūruotas kanalas neturi sulaužyti prisijungimo.
     */
    public function __construct(private readonly Container $container) {}

    public function succeeded(Admin $admin): void
    {
        $this->deliver('ftdsk admin: login, admin '.$admin->getKey().'.');
    }

    public function failed(): void
    {
        $now = CarbonImmutable::now();
        $fresh = ['since' => $now->toIso8601String(), 'count' => 0, 'last_sent' => null, 'last_attempt' => null];
        $quietSeconds = 60 * (int) config('ftdsk.alerts.admin_login.quiet_minutes');

        // add() – tik viena iš lygiagrečių užklausų pradeda seriją.
        Cache::add(self::EPISODE, $fresh, $quietSeconds);
        $state = Cache::get(self::EPISODE);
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
                ? $this->startMessage((int) $state['count'], $since)
                : 'ftdsk admin REMINDER: '.$state['count'].' failed admin login attempt(s) since '.$since.', still going on.';

            if ($this->deliver($message)) {
                $state['last_sent'] = $now->toIso8601String();
            }
        }

        Cache::put(self::EPISODE, $state, $quietSeconds);
    }

    private function startMessage(int $count, string $since): string
    {
        return 'ftdsk admin ALERT: '.$count.' failed admin login attempt(s) since '.$since.'.'."\n"
            .'Further failures are not reported one by one until there have been none for '.(int) config('ftdsk.alerts.admin_login.quiet_minutes').' min;'
            .' a reminder with the count comes every '.(int) config('ftdsk.alerts.admin_login.reminder_every_minutes').' min while they go on.'."\n"
            .'Every attempt is in the action log (login_failed).';
    }

    private function deliver(string $message): bool
    {
        try {
            $this->channel()->send($message);
        } catch (AlertChannelUnavailable|InvalidArgumentException $exception) {
            Log::error('Admin login alert not delivered.', ['error' => $exception->getMessage()]);

            return false;
        }

        return true;
    }

    /**
     * Atskiras metodas be „throws“ žymos, kaip SecondCopyMonitor::channel().
     */
    private function channel(): AlertChannel
    {
        return $this->container->make(AlertChannel::class);
    }
}
