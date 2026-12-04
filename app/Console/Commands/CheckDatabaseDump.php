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
        {key? : iškrovos raktas, pvz. db/ftdsk-20261204T013000Z.dump.age; be jo – paskutinė sėkminga}
        {--identity= : age privataus rakto failas}
        {--into= : tuščios patikros bazės vardas}';

    protected $description = 'Atkuria duomenų bazės iškrovą į tuščią bazę ir suskaičiuoja eilutes';

    public function handle(DatabaseDump $dump): int
    {
        $identity = (string) $this->option('identity');
        $database = (string) $this->option('into');
        $key = (string) ($this->argument('key') ?? $dump->lastKey());

        if ($identity === '' || $database === '' || $key === '') {
            $this->error($key === '' ? 'no dump is remembered here, pass its key' : '--identity and --into are required');

            return self::FAILURE;
        }

        $this->line('dump: '.$key);

        try {
            $counts = $dump->restoreInto($key, $identity, $database);
        } catch (Throwable $exception) {
            $this->error('the dump was NOT restored');
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($counts as $table => $rows) {
            $this->line($table.': '.$rows);
        }

        $this->line('restored into "'.$database.'"; it now holds real data, drop it when done');

        return self::SUCCESS;
    }
}
