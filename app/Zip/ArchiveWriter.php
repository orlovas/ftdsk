<?php

namespace App\Zip;

use App\Storage\OriginalCopy;
use App\Storage\OriginalStoreUnavailable;
use App\Support\StreamPath;
use DateTimeImmutable;
use Generator;
use RuntimeException;
use UnexpectedValueException;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/**
 * Sudaro vienos dalies ZIP (D-039, D-041): be suspaudimo, data descriptor ir ZIP64. Failai, vardai ir dydis
 * priklauso tik nuo dalies sąrašo; antraštėse dar yra įkėlimo laikas (UTC), bet ne sudarymo laikas.
 *
 * Diske vienu metu yra vienas originalas (ZipStream jį skaito du kartus) ir nebaigtas siųsti archyvo gabalas;
 * atmintis nuo dalies dydžio nepriklauso. Laikinus failus pašalina pats PHP (tmpfile).
 */
final class ArchiveWriter
{
    /** ZIP failo laikas ankstesnis už 1980 m. būti negali. */
    private const DOS_EPOCH = 315532800;

    public function __construct(private readonly OriginalCopy $originals) {}

    /**
     * Archyvas gabalais: kiekvienas – to paties laikino failo kelias, perrašomas paprašius kito.
     *
     * @return Generator<int, string>
     *
     * @throws UnexpectedValueException kai originalas ne tas, kuris priimtas, arba archyvas ne to dydžio
     * @throws OriginalStoreUnavailable kai saugykla neatsako ar originalas atėjo ne visas
     */
    public function chunks(PlannedPart $part): Generator
    {
        $chunkBytes = (int) config('ftdsk.zip.upload_chunk_bytes');
        $output = $this->temporaryFile();
        $path = StreamPath::of($output);
        $written = 0;

        $zip = new ZipStream(
            outputStream: $output,
            defaultCompressionMethod: CompressionMethod::STORE,
            enableZip64: false,
            defaultEnableZeroHeader: false,
            sendHttpHeaders: false,
        );

        try {
            foreach ($part->files as $file) {
                $this->add($zip, $file);

                if ($this->size($output) >= $chunkBytes) {
                    $written += $this->size($output);

                    yield $path;

                    if (! ftruncate($output, 0) || ! rewind($output)) {
                        throw new RuntimeException('Emptying the temporary file failed.');
                    }
                }
            }

            $zip->finish();
            $written += $this->size($output);

            // Tikrinama prieš paskutinį gabalą: ZipStream nepastebi, kad diskas priėmė ne viską, o įkeltas
            // netinkamas objektas liktų visam laikui.
            if ($written !== $part->bytes()) {
                throw new UnexpectedValueException(sprintf('The archive has %d bytes, %d were planned.', $written, $part->bytes()));
            }

            yield $path;
        } finally {
            fclose($output);
        }
    }

    private function add(ZipStream $zip, PlannedFile $file): void
    {
        $original = $this->temporaryFile();

        try {
            [$crc32, $sha256, $bytes] = $this->originals->copy($file->originalKey, $original);

            if ($bytes < $file->bytes) {
                // Trumpiau, nei priimta: greičiausiai nutrūko skaitymas. Tai saugyklos sutrikimas, verta bandyti dar.
                throw new OriginalStoreUnavailable('Reading '.$file->originalKey.' ended after '.$bytes.' bytes.');
            }

            if ($bytes !== $file->bytes || $sha256 !== $file->sha256 || $crc32 !== $file->crc32) {
                throw new UnexpectedValueException('The original of photo '.$file->photoId.' is not the one that was accepted.');
            }

            rewind($original);

            $zip->addFileFromStream(
                fileName: $file->name,
                stream: $original,
                lastModificationDateTime: new DateTimeImmutable('@'.max(self::DOS_EPOCH, $file->uploadedAt)),
                exactSize: $file->bytes,
            );
        } finally {
            fclose($original);
        }
    }

    /**
     * @param  resource  $file
     * @return int kiek baitų jau tikrai faile
     */
    private function size($file): int
    {
        $position = ftell($file);

        if (! fflush($file) || $position === false) {
            throw new RuntimeException('Writing to the temporary file failed.');
        }

        return $position;
    }

    /**
     * @return resource
     */
    private function temporaryFile()
    {
        return tmpfile() ?: throw new RuntimeException('Cannot create a temporary file.');
    }
}
