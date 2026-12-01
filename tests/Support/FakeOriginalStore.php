<?php

namespace Tests\Support;

use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\ZipKey;
use Closure;
use DateTimeInterface;

/**
 * Originalų saugykla atmintyje. Kaip ir tikroji sąsaja, nemoka nei trinti, nei perrašyti esančio objekto.
 */
final class FakeOriginalStore implements OriginalStore
{
    /** @var array<string, int> */
    public array $objects = [];

    /** @var array<string, string> */
    public array $contents = [];

    public bool $down = false;

    /** Kviečiama, kai visi ZIP gabalai gauti, bet objekto dar nėra: kas nutinka, kol statoma. */
    public ?Closure $beforeZipStored = null;

    /** Kiek multipart gabalų gauta. */
    public int $zipChunks = 0;

    /** Kiek kartų prašyta atsisiuntimo nuorodos: uždrausta prieiga jos neturi išduoti. */
    public int $downloadUrlsIssued = 0;

    public function uploadUrl(string $key, DateTimeInterface $expiresAt): string
    {
        return 'https://originals.test/'.$key.'?expires='.$expiresAt->getTimestamp();
    }

    public function downloadUrl(string $key, string $filename, string $contentType, DateTimeInterface $expiresAt): string
    {
        $this->downloadUrlsIssued++;

        return 'https://originals.test/'.$key.'?'.http_build_query([
            'name' => $filename,
            'type' => $contentType,
            'expires' => $expiresAt->getTimestamp(),
        ]);
    }

    public function size(string $key): ?int
    {
        if ($this->down) {
            throw new OriginalStoreUnavailable('The fake store is down.');
        }

        return $this->objects[$key] ?? null;
    }

    public function read(string $key)
    {
        if ($this->down) {
            throw new OriginalStoreUnavailable('The fake store is down.');
        }

        if (! isset($this->contents[$key])) {
            throw new OriginalStoreUnavailable('The fake store has no contents for '.$key);
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $this->contents[$key]);
        rewind($stream);

        return $stream;
    }

    public function writeZip(ZipKey $key, iterable $chunkFiles): void
    {
        if ($this->down) {
            throw new OriginalStoreUnavailable('The fake store is down.');
        }

        if (isset($this->objects[$key->value])) {
            return;
        }

        $contents = '';

        // Kaip ir tikrojoje: nepavykus pusiaukelėje objektas neatsiranda.
        foreach ($chunkFiles as $path) {
            $contents .= file_get_contents($path);
            $this->zipChunks++;
        }

        if ($this->beforeZipStored !== null) {
            ($this->beforeZipStored)();
        }

        $this->putContents($key->value, $contents);
    }

    /**
     * Tai, ką padarytų naršyklė, kai svarbus ir turinys, o ne tik dydis.
     */
    public function putContents(string $key, string $contents): void
    {
        $this->contents[$key] = $contents;
        $this->objects[$key] = strlen($contents);
    }

    /**
     * Tai, ką padarytų naršyklė: PUT pasirašyta nuoroda.
     */
    public function put(string $key, int $bytes): void
    {
        $this->objects[$key] = $bytes;
    }
}
