<?php

namespace App\Services;

use App\Models\Photo;
use App\Storage\OriginalStoreUnavailable;
use App\Uploads\StoredContent;

/**
 * Pranešimas „failas įkeltas“, bendras naršyklei ir API: kai atsiųsta suma nesutampa su objektu (S1b), eilutė
 * atmetama, kitaip objektas patikrinamas saugykloje (D-027). Būseną keičia tik PhotoTransitions.
 */
final class UploadCompletion
{
    public function __construct(
        private readonly PhotoTransitions $transitions,
        private readonly StoredContent $content,
    ) {}

    /**
     * @return array{photo: Photo, different: bool} different – saugykloje tuo raktu kitas turinys
     *
     * @throws OriginalStoreUnavailable
     */
    public function complete(Photo $photo, ?string $sha256): array
    {
        if ($sha256 !== null && $photo->deleted_at === null && $this->content->differsFor($photo->album->account_id, $photo->original_key, $photo->sha256, $sha256)) {
            return ['photo' => $this->transitions->refuseForeignContent($photo), 'different' => true];
        }

        return ['photo' => $this->transitions->verifyUpload($photo), 'different' => false];
    }
}
