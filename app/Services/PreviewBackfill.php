<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Processing\PreviewRenderer;
use App\Processing\StoredPreview;
use App\Storage\OriginalCopy;
use App\Storage\PreviewStore;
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
        private readonly PreviewStore $previews,
        private readonly PreviewRenderer $renderer,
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

            foreach ($this->renderer->render(stream_get_meta_data($temporary)['uri'], [$variant])->previews as $preview) {
                $key = Photo::previewKey($photo->album_id, $photo->id, $preview->variant, substr(hash('sha256', $preview->contents), 0, 16), $preview->extension);

                $this->previews->put($key, $preview->contents, $preview->contentType);
                $this->transitions->addPreview($photo, new StoredPreview($preview->variant, $key, strlen($preview->contents)));
            }
        } finally {
            fclose($temporary);
        }
    }
}
