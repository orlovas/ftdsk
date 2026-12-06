<?php

namespace App\Console\Commands;

use App\Services\DatabaseDump;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Serverio .env kopija antroje saugykloje (D-051), užšifruota age (DATABASE_DUMP_RECIPIENT). Turinys ateina per stdin:
 *   docker compose ... run --rm -T --no-deps app php artisan ftdsk:backup-env < /srv/ftdsk/.env
 * Paleidžia išleidimas (docker/prod/deploy.sh), kai ENV_BACKUP_ENABLED=true. Atkūrimas – žmogaus rankomis:
 *   age --decrypt --identity <privatus raktas> ftdsk-….env.age > .env
 */
class BackupEnv extends Command
{
    protected $signature = 'ftdsk:backup-env {file=php://stdin : iš kur skaityti (numatyta – stdin)}';

    protected $description = 'Įrašo užšifruotą serverio .env kopiją (iš stdin) į antrą saugyklą';

    public function handle(): int
    {
        try {
            // Neperskaitomas failas – ErrorException (Laravel paverčia įspėjimą klaida), sugaunama žemiau.
            $written = app(DatabaseDump::class)->backupEnvironment((string) file_get_contents((string) $this->argument('file')));
        } catch (Throwable $exception) {
            // Klaidos tekste turinio nėra: age jo nekartoja, o įvesties mes nerašome.
            Log::error('Environment backup failed.', ['error' => $exception->getMessage()]);
            $this->error('environment backup failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->line('written: '.$written['key']);

        return self::SUCCESS;
    }
}
