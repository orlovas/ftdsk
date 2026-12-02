<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Storage\ArchiveMismatch;
use App\Storage\ArchiveStore;
use App\Storage\ArchiveStoreUnavailable;
use App\Storage\OriginalCopy;
use App\Storage\OriginalMismatch;
use App\Storage\OriginalStoreUnavailable;
use RuntimeException;

/**
 * Vienos nuotraukos originalo kopija į antrą saugyklą (D-110, D-167).
 *
 * Originalas skaitomas iš OriginalStore vieną kartą į laikiną failą (kaip apdorojant, D-043), kartu skaičiuojamas
 * SHA-256. Jis privalo sutapti su duomenų baze: kitaip antra kopija įtvirtintų sugadintą originalą. Tik tada
 * ArchiveStore::put (jis pats dar kartą perskaito kopiją ir tikrina SHA-256) ir tik po jo PhotoTransitions::markArchived
 * (3 invariantas: archived_at dedamas tik sutapus kopijos SHA-256).
 *
 * Laikinas failas sukuriamas tmpfile(): jį pašalina pats PHP uždarius rankenėlę, todėl kode nėra failų trynimo.
 * Originalas ir jo objektas nekeičiami.
 */
final class PhotoArchiver
{
    public function __construct(
        private readonly OriginalCopy $originals,
        private readonly ArchiveStore $archive,
        private readonly PhotoTransitions $transitions,
    ) {}

    /**
     * @throws OriginalStoreUnavailable kai originalų saugykla neatsako ar skaitymas nutrūko (gauta mažiau baitų): bandyti vėliau
     * @throws ArchiveStoreUnavailable kai antra saugykla neatsako: bandyti vėliau
     * @throws OriginalMismatch kai originalas nebesutampa su duomenų baze
     * @throws ArchiveMismatch kai kopijos SHA-256 nesutampa
     * @throws RuntimeException kai originalų saugykla atsisako (4xx) arba nepavyko laikinas failas
     */
    public function archive(Photo $photo): void
    {
        if ($photo->status !== PhotoStatus::Ready || $photo->deleted_at !== null || $photo->archived_at !== null) {
            return;
        }

        $sha256 = $photo->sha256;
        $bytes = $photo->bytes;

        if ($sha256 === null || $bytes === null) {
            throw new RuntimeException('Photo '.$photo->id.' is ready but has no checksum.');
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        try {
            [, $actualSha256, $actualBytes] = $this->originals->copy($photo->original_key, $temporary);

            if ($actualBytes < $bytes) {
                // Trumpiau, nei priimta: greičiausiai nutrūko skaitymas (kaip ZIP sudarymas, ArchiveWriter). Tai
                // saugyklos sutrikimas, o ne sugadintas originalas: bandoma vėliau.
                throw new OriginalStoreUnavailable('Reading '.$photo->original_key.' ended after '.$actualBytes.' bytes.');
            }

            if ($actualBytes !== $bytes || ! hash_equals($sha256, $actualSha256)) {
                throw OriginalMismatch::of($photo->original_key, $bytes, $sha256, $actualBytes, $actualSha256);
            }

            $this->archive->put($photo->original_key, $temporary, $sha256);

            $this->transitions->markArchived($photo, $sha256);
        } finally {
            fclose($temporary);
        }
    }
}
