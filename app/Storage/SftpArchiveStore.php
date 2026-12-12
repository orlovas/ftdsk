<?php

namespace App\Storage;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\PhpseclibV3\SftpAdapter;
use League\Flysystem\PhpseclibV3\SftpConnectionProvider;
use Throwable;

/**
 * Antroji kopija SFTP serveryje: Hetzner Storage Box, vietoje – konteineris „sftp“.
 *
 * Kopija rašoma po laikinu, kiekvienam bandymui savu vardu, perskaitoma ir tik sutapus SHA-256 pervadinama į galutinį
 * raktą: po galutiniu raktu niekada nėra nepatikrinto objekto. Nesėkmės laikinas failas lieka (niekas netrinama,
 * 2 invariantas); galutinio rakto jis niekada neužima. Tokius `*.part` failus trina tik TrashPurger (ištrintų nuotraukų ir
 * senų duomenų bazės iškrovų), kiti kaupiasi, kol juos išvalo žmogus; archyvo peržiūra ar sulyginimas turi juos ignoruoti.
 *
 * Pervadinama žemo lygio „rename“, ne Filesystem::move(): pastarasis, nepavykus pervadinti, ištrina esamą paskirties
 * failą ir bando dar kartą, t. y. galėtų sunaikinti jau patikrintą kopiją.
 */
final class SftpArchiveStore implements ArchiveStore
{
    private const TEMPORARY_SUFFIX = '.part';

    /** SFTP protokolo failo tipas „katalogas“ (phpseclib NET_SFTP_TYPE_DIRECTORY). */
    private const DIRECTORY_TYPE = 2;

    private ?SftpConnectionProvider $connection = null;

    private ?FilesystemOperator $filesystem = null;

    /**
     * @param  array{host: string|null, port: int, username: string|null, password: string|null, private_key: string|null, passphrase: string|null, host_fingerprint: string|null, root: string|null, timeout_seconds: int, max_tries: int}  $config
     *
     * @throws InvalidArgumentException kai trūksta nustatymo: be jo prisijungti neįmanoma, tai ne „saugykla neatsako“
     */
    public function __construct(private readonly array $config)
    {
        foreach (['host', 'username', 'root'] as $setting) {
            if (blank($config[$setting])) {
                throw new InvalidArgumentException('ftdsk.archive.'.$setting.' is not set.');
            }
        }

        if (blank($config['password']) && blank($config['private_key'])) {
            throw new InvalidArgumentException('ftdsk.archive needs a password or a private key.');
        }
    }

    public function put(string $key, $source, string $sha256): void
    {
        if (preg_match('/^[0-9a-f]{64}$/', $sha256 = strtolower($sha256)) !== 1) {
            throw new InvalidArgumentException('Expected a SHA-256 in hex, got: '.$sha256);
        }

        // Sąsajos sutartis: šaltinis skaitomas nuo pradžios. OriginalCopy palieka rodyklę failo gale, o phpseclib skaito
        // nuo esamos vietos, todėl be atsukimo į saugyklą keliautų tuščias failas (ir ArchiveMismatch).
        if (! rewind($source)) {
            throw new InvalidArgumentException('The source of '.$key.' must be seekable.');
        }

        $this->guarded('Archiving '.$key, function () use ($key, $source, $sha256): void {
            if ($this->filesystem()->fileExists($key)) {
                $actual = $this->hashOf($key);

                if ($actual !== $sha256) {
                    throw ArchiveMismatch::existing($key, $sha256, $actual);
                }

                return;
            }

            $temporary = $key.'.'.Str::ulid().self::TEMPORARY_SUFFIX;
            $this->filesystem()->writeStream($temporary, $source);

            $actual = $this->hashOf($temporary);

            if ($actual !== $sha256) {
                throw ArchiveMismatch::copy($key, $sha256, $actual);
            }

            $this->rename($temporary, $key);
        });
    }

    public function exists(string $key): bool
    {
        return $this->guarded('Checking '.$key, fn (): bool => $this->filesystem()->fileExists($key));
    }

    public function files(string $directory): array
    {
        return $this->guarded('Listing '.$directory, function () use ($directory): array {
            if (! $this->filesystem()->directoryExists($directory)) {
                return [];
            }

            $found = [];

            foreach ($this->listing($directory) as $name => $attributes) {
                if (($attributes['type'] ?? null) !== self::DIRECTORY_TYPE && ! str_ends_with((string) $name, self::TEMPORARY_SUFFIX)) {
                    $found[] = $directory.'/'.$name;
                }
            }

            sort($found);

            return $found;
        });
    }

    public function partialFiles(string $directory = ''): array
    {
        return $this->guarded('Listing partial files', function () use ($directory): array {
            // Dingusi šaknis – klaida (listing), o dar nesukurtas pakatalogis – tuščias sąrašas, kaip files().
            if ($directory !== '' && ! $this->filesystem()->directoryExists($directory)) {
                return [];
            }

            $found = $this->partialFilesIn($directory);
            usort($found, fn (array $a, array $b): int => $a['path'] <=> $b['path']);

            return $found;
        });
    }

    public function read(string $key)
    {
        return $this->guarded('Reading '.$key, fn () => $this->filesystem()->readStream($key));
    }

    public function erase(string $key): void
    {
        $this->guarded('Erasing '.$key, function () use ($key): void {
            if ($this->filesystem()->fileExists($key)) {
                $this->filesystem()->delete($key);

                // Biblioteka nesėkmingo trynimo gali nepranešti.
                if ($this->filesystem()->fileExists($key)) {
                    throw new ArchiveStoreUnavailable('The file is still there after deleting: '.$key);
                }
            }

            // Nutrūkę kopijavimai palieka „{raktas}.{ulid}.part“ su tuo pačiu turiniu.
            $directory = dirname($key);

            if (! $this->filesystem()->directoryExists($directory)) {
                return;
            }

            foreach (array_keys($this->listing($directory)) as $name) {
                $name = (string) $name;

                if (str_starts_with($name, basename($key).'.') && str_ends_with($name, self::TEMPORARY_SUFFIX)) {
                    $this->filesystem()->delete($directory.'/'.$name);

                    if ($this->filesystem()->fileExists($directory.'/'.$name)) {
                        throw new ArchiveStoreUnavailable('The partial file is still there after deleting: '.$directory.'/'.$name);
                    }
                }
            }
        });
    }

    /**
     * Biblioteka ne visas ryšio klaidas apgaubia savo išimtimis (readStream), todėl čia gaudoma viskas: kas nėra
     * sutapimo klaida, yra „saugykla neatsako“, o pirminė išimtis lieka matoma (previous).
     */
    private function guarded(string $action, Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (ArchiveMismatch|ArchiveStoreUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ArchiveStoreUnavailable($action.' failed: '.$e->getMessage(), previous: $e);
        }
    }

    /**
     * SHA-256 to, kas dabar guli saugykloje (ne to, ką išsiuntėme). Tikrinama nuskaitant atgal: komanda saugyklos
     * pusėje (sha256sum) tikrinama su tikru Storage Box (Q-053), kol kas jos nėra.
     */
    private function hashOf(string $path): string
    {
        $stream = $this->filesystem()->readStream($path);
        $context = hash_init('sha256');

        try {
            hash_update_stream($context, $stream);
        } finally {
            fclose($stream);
        }

        return hash_final($context);
    }

    /**
     * Žemo lygio „rawlist“, ne Filesystem::listContents(): pastarasis neperskaitomą katalogą tyliai praleidžia, ir
     * ataskaita meluotų, kad nebaigtų failų nėra.
     *
     * @return list<array{path: string, bytes: int|null, modified: int|null}>
     */
    private function partialFilesIn(string $directory): array
    {
        $found = [];

        foreach ($this->listing($directory) as $name => $attributes) {
            $name = (string) $name;
            $path = $directory === '' ? $name : $directory.'/'.$name;

            if (($attributes['type'] ?? null) === self::DIRECTORY_TYPE) {
                $found = array_merge($found, $this->partialFilesIn($path));
            } elseif (str_ends_with($name, self::TEMPORARY_SUFFIX)) {
                $found[] = ['path' => $path, 'bytes' => $attributes['size'] ?? null, 'modified' => $attributes['mtime'] ?? null];
            }
        }

        return $found;
    }

    /**
     * @return array<int|string, array<string, mixed>> katalogo įrašai be „.“ ir „..“
     */
    private function listing(string $directory): array
    {
        $listing = $this->connection()->provideConnection()->rawlist($this->path($directory));

        if ($listing === false) {
            throw new ArchiveStoreUnavailable('Listing the directory "'.$directory.'" failed.');
        }

        unset($listing['.'], $listing['..']);

        return $listing;
    }

    private function rename(string $from, string $to): void
    {
        if (! $this->connection()->provideConnection()->rename($this->path($from), $this->path($to))) {
            throw new ArchiveStoreUnavailable('Renaming '.$from.' to '.$to.' failed.');
        }
    }

    private function path(string $key): string
    {
        return rtrim((string) $this->config['root'], '/').'/'.$key;
    }

    private function connection(): SftpConnectionProvider
    {
        return $this->connection ??= new SftpConnectionProvider(
            (string) $this->config['host'],
            (string) $this->config['username'],
            $this->config['password'],
            $this->config['private_key'],
            $this->config['passphrase'],
            $this->config['port'],
            false,
            $this->config['timeout_seconds'],
            $this->config['max_tries'],
            $this->config['host_fingerprint'],
        );
    }

    private function filesystem(): FilesystemOperator
    {
        return $this->filesystem ??= new Filesystem(new SftpAdapter($this->connection(), (string) $this->config['root']));
    }
}
