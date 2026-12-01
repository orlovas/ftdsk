<?php

namespace App\Zip;

use App\Enums\ZipPartState;
use App\Models\Album;
use App\Models\ZipPart;
use App\Storage\OriginalStore;
use App\Storage\ZipKey;
use UnexpectedValueException;

/**
 * „building“ dalį paverčia objektu saugykloje ir pažymi „ready“. Kartoti galima: esantis objektas neperrašomas.
 */
final class ZipPartBuilder
{
    public function __construct(
        private readonly ZipPlanner $planner,
        private readonly ArchiveWriter $archive,
        private readonly OriginalStore $originals,
    ) {}

    public function build(ZipPart $part): void
    {
        // Albumas ir dalis skaitomi iš naujo: nuo užduoties pastatymo galėjo pasikeisti slaptažodis ar nuotraukos.
        $part = ZipPart::query()->findOrFail($part->id);
        $album = Album::query()->findOrFail($part->album_id);

        if ($part->state !== ZipPartState::Building || $album->published_at === null || $album->trashed_at !== null
            || (int) $album->epoch !== $part->epoch) {
            return;
        }

        $planned = null;

        foreach ($this->planner->plan($album) as $candidate) {
            if ($candidate->number === $part->number && $candidate->manifestHash() === $part->manifest_hash) {
                $planned = $candidate;
            }
        }

        if ($planned === null) {
            $this->finish($part, ZipPartState::Stale);

            return;
        }

        $key = new ZipKey($album, $part->number, $part->manifest_hash);

        // Eilutę kuria kitas kodas; raktams išsiskyrus „ready“ dalis rodytų į neegzistuojantį objektą.
        if ($part->key !== $key->value) {
            throw new UnexpectedValueException('Part '.$part->id.' has key '.$part->key.', expected '.$key->value.'.');
        }

        $this->originals->writeZip($key, $this->archive->chunks($planned));

        $size = $this->originals->size($key->value);

        if ($size !== $planned->bytes()) {
            throw new UnexpectedValueException(sprintf('%s has %s bytes, %d were planned.', $key->value, $size ?? 'no', $planned->bytes()));
        }

        $this->finish($part, ZipPartState::Ready);
    }

    /** Tik iš „building“: kol statėme, dalį galėjo pažymėti „stale“ ar „deleted“, ir to perrašyti negalima. */
    private function finish(ZipPart $part, ZipPartState $state): void
    {
        ZipPart::query()->whereKey($part->id)->where('state', ZipPartState::Building)->update(['state' => $state]);
    }
}
