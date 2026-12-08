<?php

namespace App\Services;

use App\Models\Photo;
use App\Processing\RenderedPreview;
use App\Processing\StoredPreview;
use App\Storage\PreviewStore;

/**
 * Paruoštų variantų įrašymas į PreviewStore: raktas iš turinio maišos (naujas turinys – naujas raktas, 5 invariantas).
 * Vienas kelias ir apdorojimui (PhotoProcessor), ir trūkstamo varianto papildymui (PreviewBackfill).
 */
final class PreviewWriter
{
    public function __construct(private readonly PreviewStore $previews) {}

    /**
     * @param  list<RenderedPreview>  $rendered
     * @return list<StoredPreview>
     */
    public function store(Photo $photo, array $rendered): array
    {
        $stored = [];

        foreach ($rendered as $preview) {
            $key = Photo::previewKey($photo->album_id, $photo->id, $preview->variant, substr(hash('sha256', $preview->contents), 0, 16), $preview->extension);

            $this->previews->put($key, $preview->contents, $preview->contentType);
            $stored[] = new StoredPreview($preview->variant, $key, strlen($preview->contents));
        }

        return $stored;
    }
}
