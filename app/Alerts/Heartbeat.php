<?php

namespace App\Alerts;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Išorinis heartbeat (Q-076): GET į healthchecks.io adresą iš ftdsk.heartbeat. Adresas skaitomas paleidimo metu, ne
 * tvarkaraščio aprašymo metu. Nepavykęs pingas nieko nestabdo: jį pastebės pats healthchecks.io. Žurnale tik nustatymo
 * vardas ir klaidos klasė – adresas yra slaptas (kas jį žino, gali „pinginti“ vietoj serverio).
 */
final class Heartbeat
{
    public static function ping(string $setting): void
    {
        $url = config('ftdsk.heartbeat.'.$setting);

        if (blank($url)) {
            return;
        }

        $url = is_string($url) ? trim($url) : '';
        $parts = parse_url($url);

        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            Log::warning('Heartbeat URL must use https://.', ['heartbeat' => $setting]);

            return;
        }

        try {
            Http::timeout((int) config('ftdsk.heartbeat.timeout_seconds'))->get($url)->throw();
        } catch (Throwable $exception) {
            Log::warning('Heartbeat ping failed.', ['heartbeat' => $setting, 'error' => $exception::class]);
        }
    }
}
