<?php

namespace App\Console\Commands;

use App\Alerts\AlertChannel;
use App\Alerts\AlertChannelUnavailable;
use App\Services\DatabaseDump;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Duomenų bazės iškrova į antrą saugyklą (D-147). Pagal tvarkaraštį kartą per parą (routes/console.php, tik su
 * DATABASE_DUMP_ENABLED=true). Nepavykus tada pat siunčiamas perspėjimas: tyliai neveikianti atsarginė kopija
 * blogiau už jokią. Perspėjimo nebus, jei sustos pats scheduler,
 * procesą kas nors nutrauks (SIGKILL, atmintis) ar ALERTS_DRIVER=log: tam skirtas išorinis heartbeat (Q-076, PR 7).
 */
class DumpDatabase extends Command
{
    protected $signature = 'ftdsk:dump-database';

    protected $description = 'Įrašo užšifruotą duomenų bazės iškrovą į antrą saugyklą';

    public function handle(): int
    {
        try {
            // Sukuriama čia, ne per parametrą: blogai nustatyta antra saugykla (pvz., be ARCHIVE_HOST_FINGERPRINT) meta
            // klaidą jau kuriant, o apie ją irgi turi ateiti perspėjimas.
            $written = app(DatabaseDump::class)->create();
        } catch (Throwable $exception) {
            Log::error('Database dump failed.', ['error' => $exception->getMessage()]);
            $this->error('database dump failed');
            $this->line($exception->getMessage());
            $this->notifyOperator();

            return self::FAILURE;
        }

        Log::info('Database dump written.', $written);
        $this->line('written: '.$written['key']);
        $this->line('bytes: '.$written['bytes']);

        return self::SUCCESS;
    }

    /**
     * Kanalas sukuriamas tik čia: blogai nustatytas Telegram neturi sutrukdyti pačiai iškrovai. Žinutėje – jokių
     * klaidos detalių (ji eina į trečiosios šalies serverį).
     */
    private function notifyOperator(): void
    {
        if (! (bool) config('ftdsk.database_dump.enabled')) {
            return;
        }

        try {
            app(AlertChannel::class)->send('ftdsk: the daily database dump failed. See the log, then run: php artisan ftdsk:dump-database');
        } catch (AlertChannelUnavailable|InvalidArgumentException $exception) {
            Log::error('Database dump alert not sent.', ['error' => $exception->getMessage()]);
        }
    }
}
