<?php

namespace Tests\Support;

use App\Storage\ArchiveMismatch;
use App\Storage\ArchiveStore;
use App\Storage\ArchiveStoreUnavailable;
use Closure;
use InvalidArgumentException;

/**
 * Antra saugykla atmintyje. Kaip ir tikroji sąsaja, nemoka nei trinti, nei perrašyti esančio objekto; kaip ir
 * SftpArchiveStore, šaltinį skaito nuo pradžios ir sutikrina SHA-256.
 */
final class FakeArchiveStore implements ArchiveStore
{
    /** @var array<string, string> */
    public array $contents = [];

    public bool $down = false;

    /** @var list<array{path: string, bytes: int|null, modified: int|null}> */
    public array $partials = [];

    /** Kiek kartų kviestas put(): net nepavykusių. */
    public int $puts = 0;

    /** Kitas put() įrašo kitokį turinį, nei gavo: kaip sugedęs ryšys ar diskas (ArchiveMismatch::copy). */
    public bool $corruptNextWrite = false;

    /** Kas nutinka, kol kopija skaitoma. */
    public ?Closure $onRead = null;

    public function put(string $key, $source, string $sha256): void
    {
        $this->puts++;

        if (preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1) {
            throw new InvalidArgumentException('The checksum must be 64 hex characters.');
        }

        if (! rewind($source)) {
            throw new InvalidArgumentException('The source of '.$key.' must be seekable.');
        }

        if ($this->down) {
            throw new ArchiveStoreUnavailable('The fake archive is down.');
        }

        $contents = (string) stream_get_contents($source);

        if (isset($this->contents[$key])) {
            $existing = hash('sha256', $this->contents[$key]);

            if ($existing !== $sha256) {
                throw ArchiveMismatch::existing($key, $sha256, $existing);
            }

            return;
        }

        $stored = $this->corruptNextWrite ? $contents.'x' : $contents;
        $this->corruptNextWrite = false;

        if (hash('sha256', $stored) !== $sha256) {
            // Po galutiniu raktu naujo objekto nelieka (kaip SftpArchiveStore).
            throw ArchiveMismatch::copy($key, $sha256, hash('sha256', $stored));
        }

        $this->contents[$key] = $stored;
    }

    public function exists(string $key): bool
    {
        if ($this->down) {
            throw new ArchiveStoreUnavailable('The fake archive is down.');
        }

        return isset($this->contents[$key]);
    }

    public function files(string $directory): array
    {
        if ($this->down) {
            throw new ArchiveStoreUnavailable('The fake archive is down.');
        }

        $found = array_values(array_filter(array_keys($this->contents), fn (string $key): bool => dirname($key) === $directory));
        sort($found);

        return $found;
    }

    public function partialFiles(string $directory = ''): array
    {
        if ($this->down) {
            throw new ArchiveStoreUnavailable('The fake archive is down.');
        }

        return array_values(array_filter(
            $this->partials,
            fn (array $file): bool => $directory === '' || str_starts_with($file['path'], $directory.'/'),
        ));
    }

    public function read(string $key)
    {
        if ($this->down || ! isset($this->contents[$key])) {
            throw new ArchiveStoreUnavailable('The fake archive is down or has no '.$key);
        }

        if ($this->onRead !== null) {
            ($this->onRead)();
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $this->contents[$key]);
        rewind($stream);

        return $stream;
    }

    public function erase(string $key): void
    {
        if ($this->down) {
            throw new ArchiveStoreUnavailable('The fake archive is down.');
        }

        unset($this->contents[$key]);
        // Kaip SftpArchiveStore: su raktu dingsta ir jo *.part, o *.part kelią galima ištrinti ir patį.
        $this->partials = array_values(array_filter(
            $this->partials,
            fn (array $file): bool => $file['path'] !== $key && ! str_starts_with($file['path'], $key.'.'),
        ));
    }

    /** Ką ten įdėtų kitas procesas ar žmogus: objektas po galutiniu raktu, kurio kopijavimas nepadarė. */
    public function place(string $key, string $contents): void
    {
        $this->contents[$key] = $contents;
    }
}
