<?php

namespace App\Console\Commands;

use App\Alerts\AlertChannel;
use App\Alerts\AlertChannelUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Pranešimas operatoriui, kad serveris buvo paleistas iš naujo ir vėl veikia (PR 7). Paleidžia tvarkaraštis, todėl žinutė
 * ateina tik tada, kai pakilo Docker, duomenų bazė ir tvarkaraštis. /proc/uptime konteineryje rodo serverio, ne konteinerio
 * laiką: išleidimas ar konteinerio perkrovimas žinutės nesukelia. Vienas paleidimas – viena žinutė (paleidimo laikas talpykloje).
 */
class ServerStarted extends Command
{
    private const REPORTED = 'alerts:server-started';

    /** Tas pats paleidimas, nors jo laikas, skaičiuojamas iš uptime, kas kartą šiek tiek kitoks. */
    private const SAME_BOOT_SECONDS = 120;

    protected $signature = 'ftdsk:server-started {--uptime-file=/proc/uptime : iš kur skaityti, kiek laiko veikia sistema}';

    protected $description = 'Praneša į perspėjimų kanalą, kad serveris neseniai paleistas ir vėl veikia';

    public function handle(): int
    {
        $uptime = (int) (float) explode(' ', trim((string) file_get_contents((string) $this->option('uptime-file'))))[0];
        $within = 60 * (int) config('ftdsk.alerts.server_started.within_minutes');

        if ($uptime > $within) {
            $this->line('up for '.intdiv($uptime, 60).' min, nothing to report');

            return self::SUCCESS;
        }

        $bootedAt = CarbonImmutable::now('UTC')->subSeconds($uptime);
        $reported = Cache::get(self::REPORTED);

        if (is_int($reported) && abs($bootedAt->getTimestamp() - $reported) < self::SAME_BOOT_SECONDS) {
            $this->line('this start is already reported');

            return self::SUCCESS;
        }

        try {
            app(AlertChannel::class)->send('ftdsk: the server started at '.$bootedAt->format('Y-m-d H:i').' UTC and runs again (scheduler is up).');
        } catch (AlertChannelUnavailable|InvalidArgumentException $exception) {
            // Neįsimenama: kitas paleidimas po check_every_minutes bandys dar kartą.
            Log::error('Server start alert not sent.', ['error' => $exception->getMessage()]);
            $this->error('not sent: '.$exception->getMessage());

            return self::FAILURE;
        }

        Cache::forever(self::REPORTED, $bootedAt->getTimestamp());
        $this->line('reported');

        return self::SUCCESS;
    }
}
