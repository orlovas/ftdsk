<?php

namespace Tests\Support;

use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use DateTimeInterface;

/**
 * Originalų saugykla atmintyje. Kaip ir tikroji sąsaja, nemoka nei trinti, nei perrašyti.
 */
final class FakeOriginalStore implements OriginalStore
{
    /** @var array<string, int> */
    public array $objects = [];

    public bool $down = false;

    public function uploadUrl(string $key, DateTimeInterface $expiresAt): string
    {
        return 'https://originals.test/'.$key.'?expires='.$expiresAt->getTimestamp();
    }

    public function size(string $key): ?int
    {
        if ($this->down) {
            throw new OriginalStoreUnavailable('The fake store is down.');
        }

        return $this->objects[$key] ?? null;
    }

    /**
     * Tai, ką padarytų naršyklė: PUT pasirašyta nuoroda.
     */
    public function put(string $key, int $bytes): void
    {
        $this->objects[$key] = $bytes;
    }
}
