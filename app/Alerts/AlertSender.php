<?php

namespace App\Alerts;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Vienintelė vieta, kur perspėjimas siunčiamas „ir nenukrentama“ (08 taisyklė 7): DumpDatabase, SecondCopyMonitor,
 * AdminLoginAlerts ir ServerStarted nebelaiko savo kopijų. Grąžina, ar žinutė išsiųsta; ką daryti toliau, sprendžia
 * kvietėjas (ServerStarted – ar įsiminti paleidimą, SecondCopyMonitor – ar atidaryti epizodą, AdminLoginAlerts – ar
 * pažymėti žinutę išsiųsta).
 *
 * Kanalas imamas tik siunčiant: blogai sukonfigūruotas kanalas (pvz., Telegram be žetono) neturi sustabdyti komandų,
 * kurioms jis nereikalingas, pirmiausia iškrovos ir kopijavimo. Gaudomos tik dvi išimtys; bet kokia kita (klaida kode)
 * eina toliau (14 taisyklė).
 */
final class AlertSender
{
    public function __construct(private readonly Container $container) {}

    /**
     * @param  string  $failureLog  žurnalo pranešimas, kai žinutė nepristatyta (kiekvienas kvietėjas turi savo)
     * @param  array<string, mixed>  $context  papildomi žurnalo laukai; „error“ pridedamas čia
     */
    public function send(string $message, string $failureLog, array $context = []): bool
    {
        try {
            $this->channel()->send($message);
        } catch (AlertChannelUnavailable|InvalidArgumentException $exception) {
            // InvalidArgumentException – kanalas sukonfigūruotas neteisingai (nėra žetono, nežinomas draiveris).
            // Tai neturi nutraukti kvietėjo darbo; žurnale pasakyta kodėl.
            Log::error($failureLog, [...$context, 'error' => $exception->getMessage()]);

            return false;
        }

        return true;
    }

    /**
     * Atskiras metodas be „throws“ žymos: neteisingai sukonfigūruotas kanalas meta InvalidArgumentException
     * (AppServiceProvider, TelegramAlertChannel), o Container::make jos nedeklaruoja.
     */
    private function channel(): AlertChannel
    {
        return $this->container->make(AlertChannel::class);
    }
}
