<?php

namespace App\Services;

use App\Storage\ArchiveStore;
use App\Support\StreamPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use RuntimeException;

/**
 * Duomenų bazės iškrova į antrą saugyklą (D-147, B-02 PR 6): pg_dump -Fc, iškart šifruojamas age viešuoju raktu.
 * Neužšifruota iškrova į diską nepatenka. Į saugyklą rašo tik per ArchiveStore (6 invariantas), kuris perskaito
 * įrašytą failą ir sutikrina SHA-256. Nieko netrina.
 * Ta pačia grandine į „env/“ keliauja ir serverio .env kopija (D-051): ją išleidimas paduoda per stdin.
 */
final class DatabaseDump
{
    /** Laikinos jungties su patikros baze pavadinimas. */
    private const CHECK_CONNECTION = 'database_dump_check';

    public function __construct(private readonly ArchiveStore $archive) {}

    /**
     * @return array{key: string, bytes: int} kur įrašyta ir kokio dydžio
     *
     * @throws InvalidArgumentException kai trūksta nustatymo
     * @throws RuntimeException kai pg_dump ar age nepavyko, arba antra saugykla iškrovos nepriėmė
     */
    public function create(): array
    {
        $key = config('ftdsk.database_dump.directory').'/ftdsk-'.Carbon::now('UTC')->format('Ymd\THis\Z').'.dump.age';

        return $this->encryptToArchive($key, 'pg_dump --format=custom | age --encrypt --recipient "$AGE_RECIPIENT" > "$DUMP_FILE"');
    }

    /**
     * Serverio .env kopija (D-051), užšifruota tuo pačiu viešuoju raktu. Turinys eina tik į age stdin: neužšifruotas
     * į diską, komandos eilutę ir žurnalą nepatenka.
     *
     * @return array{key: string, bytes: int}
     *
     * @throws InvalidArgumentException kai trūksta nustatymo arba turinys tuščias
     * @throws RuntimeException kai age nepavyko arba antra saugykla kopijos nepriėmė
     */
    public function backupEnvironment(string $contents): array
    {
        if (trim($contents) === '') {
            throw new InvalidArgumentException('The environment file is empty.');
        }

        $key = config('ftdsk.database_dump.env_directory').'/ftdsk-'.Carbon::now('UTC')->format('Ymd\THis\Z').'.env.age';

        return $this->encryptToArchive($key, 'age --encrypt --recipient "$AGE_RECIPIENT" > "$DUMP_FILE"', $contents);
    }

    /**
     * @return array{key: string, bytes: int}
     */
    private function encryptToArchive(string $key, string $script, ?string $input = null): array
    {
        $recipient = config('ftdsk.database_dump.recipient');

        if (blank($recipient)) {
            throw new InvalidArgumentException('DATABASE_DUMP_RECIPIENT is not set.');
        }

        // Per klaidą įrašytą privatų raktą age pakartotų savo klaidos tekste, o šis patektų į žurnalą. Reikšmės nerodome.
        if (! str_starts_with((string) $recipient, 'age1')) {
            throw new InvalidArgumentException('DATABASE_DUMP_RECIPIENT is not an age public key (it must start with "age1").');
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        try {
            $path = StreamPath::of($temporary);

            $this->shell($script, [
                'AGE_RECIPIENT' => (string) $recipient,
                'DUMP_FILE' => $path,
            ], $input);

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
     * Naujausia iškrova antroje saugykloje (varduose – UTC laikas). Klausiama pačios saugyklos, ne programos: patikra
     * veikia ir kitame kompiuteryje, ir praradus serverį su baze.
     */
    public function latestKey(): ?string
    {
        $keys = array_filter(
            $this->archive->files((string) config('ftdsk.database_dump.directory')),
            fn (string $key): bool => str_ends_with($key, '.dump.age'),
        );

        return $keys === [] ? null : max($keys);
    }

    /**
     * Patikra, kad iškrova atkuriama (B-02, PR 6, 5 priėmimo punktas): iššifruoja privačiu raktu ir atkuria į TUŠČIĄ
     * bazę. Bazės nei kuria, nei trina – tai daro žmogus. Į programos bazę ir į netuščią bazę nerašo.
     *
     * @param  string  $identity  age privataus rakto failas
     * @return array<string, int> eilučių skaičius pagrindinėse lentelėse po atkūrimo
     *
     * @throws InvalidArgumentException kai netinka raktas ar paskirties bazė
     * @throws RuntimeException kai iškrovos nėra, nepavyko iššifruoti ar atkurti
     */
    public function restoreInto(string $key, string $identity, string $database): array
    {
        if (! is_readable($identity)) {
            throw new InvalidArgumentException('Cannot read the identity file '.$identity.'.');
        }

        if ($database === $this->postgresEnvironment()['PGDATABASE']) {
            throw new InvalidArgumentException('Refusing to restore into the application database.');
        }

        $connection = $this->connectTo($database);

        try {
            // Visos ne sisteminės schemos ir visi objektai (lentelės, rodiniai, sekos), ir tie, į kuriuos neturime teisių.
            $occupied = DB::connection($connection)->table('pg_catalog.pg_class as c')
                ->join('pg_catalog.pg_namespace as n', 'n.oid', '=', 'c.relnamespace')
                ->where('n.nspname', 'not like', 'pg\_%')
                ->where('n.nspname', '<>', 'information_schema')
                ->exists();

            if ($occupied) {
                throw new InvalidArgumentException('The database "'.$database.'" is not empty.');
            }

            $this->restore($key, $identity, $database);

            $counts = [];

            foreach ((array) config('ftdsk.database_dump.check_tables') as $table) {
                $counts[(string) $table] = DB::connection($connection)->table((string) $table)->count();
            }

            return $counts;
        } finally {
            DB::purge($connection);
        }
    }

    private function restore(string $key, string $identity, string $database): void
    {
        if (! $this->archive->exists($key)) {
            throw new RuntimeException('There is no dump '.$key.' in the second storage.');
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        try {
            $source = $this->archive->read($key);

            try {
                if (stream_copy_to_stream($source, $temporary) === false || ! fflush($temporary)) {
                    throw new RuntimeException('Writing to the temporary file failed.');
                }
            } finally {
                fclose($source);
            }

            // Viena transakcija: nepavykus (taip pat ir kai age pačioje pabaigoje atmeta nutrūkusį ar pakeistą failą)
            // patikros bazėje nelieka pusės duomenų.
            $this->shell('age --decrypt --identity "$AGE_IDENTITY" "$DUMP_FILE" | pg_restore --single-transaction --no-owner --no-privileges --dbname="$PGDATABASE"', [
                'AGE_IDENTITY' => $identity,
                'DUMP_FILE' => StreamPath::of($temporary),
                'PGDATABASE' => $database,
            ]);
        } finally {
            fclose($temporary);
        }
    }

    private function connectTo(string $database): string
    {
        config(['database.connections.'.self::CHECK_CONNECTION => ['database' => $database] + $this->connectionConfig()]);

        return self::CHECK_CONNECTION;
    }

    /**
     * Vykdo su „pipefail“: nepavykus bet kuriai grandinės daliai, nepavyksta visa. Reikšmės perduodamos aplinkos
     * kintamaisiais; bazės slaptažodis į jokią komandos eilutę nepatenka (viešas raktas ir failų keliai – patenka).
     * Laiko ribą prižiūri „timeout“: jis nutraukia visą procesų grupę, ne tik „bash“.
     *
     * @param  array<string, string>  $environment
     */
    private function shell(string $script, array $environment, ?string $input = null): void
    {
        $seconds = (int) config('ftdsk.database_dump.timeout_seconds');

        $result = Process::env($environment + $this->postgresEnvironment())
            // Atsarga virš „timeout“ ribos: PHP nutraukia tik jei ir šis nesuveiktų.
            ->timeout($seconds + 60)
            ->input($input)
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
        $config = $this->connectionConfig();

        return [
            'PGHOST' => (string) $config['host'],
            'PGPORT' => (string) $config['port'],
            'PGDATABASE' => (string) $config['database'],
            'PGUSER' => (string) $config['username'],
            'PGPASSWORD' => (string) $config['password'],
            'PGSSLMODE' => (string) ($config['sslmode'] ?? 'prefer'),
        ];
    }

    /**
     * @return array<string, mixed> programos PostgreSQL jungties nustatymai (DB_URL jau išskaidytas)
     */
    private function connectionConfig(): array
    {
        $name = (string) config('ftdsk.database_dump.connection');
        $config = (new ConfigurationUrlParser)->parseConfiguration((array) config('database.connections.'.$name));

        if (($config['driver'] ?? null) !== 'pgsql') {
            throw new InvalidArgumentException('The connection "'.$name.'" is not PostgreSQL.');
        }

        // Be „url“: kitaip jis nustelbtų pakeistą bazės vardą.
        unset($config['url']);

        return $config;
    }
}
