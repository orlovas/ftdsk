<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Media\MediaRegistry;
use App\Models\Photo;
use App\Storage\OriginalCopy;
use App\Support\StreamPath;
use RuntimeException;
use UnexpectedValueException;

/**
 * Trūkstamo varianto papildymas jau paruoštai nuotraukai (D-283: web size nuotraukoms, apdorotoms prieš jį). Kaip
 * PhotoProcessor: originalas tik skaitomas į laikiną failą (tmpfile, pašalina pats PHP), jo suma turi sutapti su duomenų
 * baze, variantas be metaduomenų įrašomas į PreviewStore nauju raktu, eilutė – PhotoTransitions::addPreview().
 * Originalas niekada nekeičiamas (1 invariantas).
 */
final class PreviewBackfill
{
    public function __construct(
        private readonly OriginalCopy $originals,
        private readonly PreviewWriter $writer,
        private readonly MediaRegistry $media,
        private readonly PhotoTransitions $transitions,
    ) {}

    public function add(Photo $photo, string $variant): void
    {
        if ($photo->status !== PhotoStatus::Ready || $photo->deleted_at !== null || $photo->previews()->where('variant', $variant)->exists()) {
            return;
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        try {
            [, $sha256] = $this->originals->copy($photo->original_key, $temporary);

            if ($sha256 !== $photo->sha256) {
                throw new UnexpectedValueException('The original does not match its SHA-256 in the database.');
            }

            $rendered = $this->media->handlerFor($photo->kind)->render(StreamPath::of($temporary), [$variant]);

            // Jei eilutę per tą laiką įrašė kita užduotis, šis objektas lieka saugykloje be eilutės (nieko netriname, 2 invariantas).
            foreach ($this->writer->store($photo, $rendered->previews) as $stored) {
                $this->transitions->addPreview($photo, $stored);
            }
        } finally {
            fclose($temporary);
        }
    }
}
