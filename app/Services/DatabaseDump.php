<?php

namespace App\Services;

use App\Storage\ArchiveStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use RuntimeException;

/**
 * Duomenų bazės iškrova į antrą saugyklą (D-147, B-02 PR 6): pg_dump -Fc, iškart šifruojamas age viešuoju raktu.
 * Neužšifruota iškrova į diską nepatenka. Į saugyklą rašo tik per ArchiveStore (6 invariantas), kuris perskaito
 * įrašytą failą ir sutikrina SHA-256. Nieko netrina.
 */
final class DatabaseDump
{
    public function __construct(private readonly ArchiveStore $archive) {}

    /**
     * @return array{key: string, bytes: int} kur įrašyta ir kokio dydžio
     *
     * @throws InvalidArgumentException kai trūksta nustatymo
     * @throws RuntimeException kai pg_dump ar age nepavyko, arba antra saugykla iškrovos nepriėmė
     */
    public function create(): array
    {
        $recipient = config('ftdsk.database_dump.recipient');

        if (blank($recipient)) {
            throw new InvalidArgumentException('DATABASE_DUMP_RECIPIENT is not set.');
        }

        // Per klaidą įrašytą privatų raktą age pakartotų savo klaidos tekste, o šis patektų į žurnalą. Reikšmės nerodome.
        if (! str_starts_with((string) $recipient, 'age1')) {
            throw new InvalidArgumentException('DATABASE_DUMP_RECIPIENT is not an age public key (it must start with "age1").');
        }

        $key = config('ftdsk.database_dump.directory').'/ftdsk-'.Carbon::now('UTC')->format('Ymd\THis\Z').'.dump.age';
        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        try {
            $path = stream_get_meta_data($temporary)['uri'];

            $this->shell('pg_dump --format=custom | age --encrypt --recipient "$AGE_RECIPIENT" > "$DUMP_FILE"', [
                'AGE_RECIPIENT' => (string) $recipient,
                'DUMP_FILE' => $path,
            ]);

            $bytes = fstat($temporary)['size'] ?? 0;
            $sha256 = hash_file('sha256', $path);

            if ($bytes === 0 || $sha256 === false) {
                throw new RuntimeException('The dump is empty.');
            }

            $this->archive->put($key, $temporary, $sha256);
        } finally {
            fclose($temporary);
        }

        return ['key' => $key, 'bytes' => $bytes];
    }

    /**
     * Vykdo su „pipefail“: nepavykus bet kuriai grandinės daliai, nepavyksta visa. Reikšmės perduodamos aplinkos
     * kintamaisiais; bazės slaptažodis į jokią komandos eilutę nepatenka (viešas raktas ir failų keliai – patenka).
     * Laiko ribą prižiūri „timeout“: jis nutraukia visą procesų grupę, ne tik „bash“.
     *
     * @param  array<string, string>  $environment
     */
    private function shell(string $script, array $environment): void
    {
        $seconds = (int) config('ftdsk.database_dump.timeout_seconds');

        $result = Process::env($environment + $this->postgresEnvironment())
            // Atsarga virš „timeout“ ribos: PHP nutraukia tik jei ir šis nesuveiktų.
            ->timeout($seconds + 60)
            ->run(['timeout', '--kill-after=10', (string) $seconds, 'bash', '-o', 'pipefail', '-c', $script]);

        if ($result->failed()) {
            throw new RuntimeException('Exit code '.$result->exitCode().': '.trim($result->errorOutput()));
        }
    }

    /**
     * Prisijungimas tais pačiais nustatymais kaip programos, libpq kintamaisiais.
     *
     * @return array<string, string>
     */
    private function postgresEnvironment(): array
    {
        $name = (string) config('ftdsk.database_dump.connection');
        $config = (new ConfigurationUrlParser)->parseConfiguration((array) config('database.connections.'.$name));

        if (($config['driver'] ?? null) !== 'pgsql') {
            throw new InvalidArgumentException('The connection "'.$name.'" is not PostgreSQL.');
        }

        return [
            'PGHOST' => (string) $config['host'],
            'PGPORT' => (string) $config['port'],
            'PGDATABASE' => (string) $config['database'],
            'PGUSER' => (string) $config['username'],
            'PGPASSWORD' => (string) $config['password'],
            'PGSSLMODE' => (string) ($config['sslmode'] ?? 'prefer'),
        ];
    }
}
