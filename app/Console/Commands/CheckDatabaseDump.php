<?php

namespace App\Console\Commands;

use App\Services\DatabaseDump;
use Illuminate\Console\Command;
use Throwable;

/**
 * Operatoriaus patikra, kad iškrova atkuriama į tuščią bazę (D-147). Reikia privataus age rakto, todėl tvarkaraštyje
 * jos nėra: serveryje tas raktas nelaikomas. Patikros bazę sukuria ir po to ištrina žmogus.
 */
class CheckDatabaseDump extends Command
{
    protected $signature = 'ftdsk:check-database-dump
        {key? : iškrovos raktas, pvz. db/ftdsk-20261204T013000Z.dump.age; be jo – naujausia saugykloje}
        {--identity= : age privataus rakto failas}
        {--into= : tuščios patikros bazės vardas}';

    protected $description = 'Atkuria duomenų bazės iškrovą į tuščią bazę ir suskaičiuoja eilutes';

    public function handle(): int
    {
        $identity = (string) $this->option('identity');
        $database = (string) $this->option('into');
        if ($identity === '' || $database === '') {
            $this->error('--identity and --into are required');

            return self::FAILURE;
        }

        try {
            $dump = app(DatabaseDump::class);
            $key = (string) ($this->argument('key') ?? $dump->latestKey());

            if ($key === '') {
                $this->error('there is no dump in the second storage');

                return self::FAILURE;
            }

            $this->line('dump: '.$key);
            $counts = $dump->restoreInto($key, $identity, $database);
        } catch (Throwable $exception) {
            $this->error('the check FAILED');
            $this->line($exception->getMessage());
            // Atkūrimas yra viena transakcija, bet klaida galėjo įvykti ir po jos (skaičiuojant eilutes).
            $this->line('if "'.$database.'" is not empty now, it may hold real data: drop it');

            return self::FAILURE;
        }

        foreach ($counts as $table => $rows) {
            $this->line($table.': '.$rows);
        }

        $this->line('restored into "'.$database.'"; it now holds real data, drop it when done');

        return self::SUCCESS;
    }
}
