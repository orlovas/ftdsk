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
 * galiojimas). Skaičius apytikslis: lygiagrečios nesėkmės gali vieną kitą perrašyti, žurnale action_log yra kiekviena.
 *
 * Neišsiųsta žinutė prisijungimo nesustabdo (prisijungimas svarbesnis už perspėjimą): priežastis rašoma į žurnalą.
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
        $quietSeconds = 60 * (int) config('ftdsk.alerts.admin_login.quiet_minutes');
        $now = CarbonImmutable::now();
        $state = Cache::get(self::EPISODE);

        if (! is_array($state)) {
            $state = ['since' => $now->toIso8601String(), 'count' => 1, 'last_sent' => $now->toIso8601String()];

            // add() – tik viena iš lygiagrečių užklausų pradeda seriją ir siunčia žinutę.
            if (Cache::add(self::EPISODE, $state, $quietSeconds)) {
                if (! $this->deliver($this->startMessage())) {
                    // Būsena rašoma tik pavykus išsiųsti: kita nesėkmė bandys vėl.
                    Cache::forget(self::EPISODE);
                }

                return;
            }

            $state = Cache::get(self::EPISODE);

            if (! is_array($state)) {
                return;
            }
        }

        $state['count'] = (int) ($state['count'] ?? 0) + 1;
        $since = CarbonImmutable::parse((string) ($state['since'] ?? $now->toIso8601String()));
        $lastSent = CarbonImmutable::parse((string) ($state['last_sent'] ?? $since->toIso8601String()));

        if ($lastSent->addMinutes((int) config('ftdsk.alerts.admin_login.reminder_every_minutes'))->lessThanOrEqualTo($now)
            && $this->deliver('ftdsk admin REMINDER: '.$state['count'].' failed admin login attempt(s) since '.$since->format('Y-m-d H:i T').', still going on.')) {
            $state['last_sent'] = $now->toIso8601String();
        }

        Cache::put(self::EPISODE, $state, $quietSeconds);
    }

    private function startMessage(): string
    {
        return 'ftdsk admin ALERT: failed admin login attempt.'."\n"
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
