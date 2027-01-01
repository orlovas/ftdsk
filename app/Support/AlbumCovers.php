<?php

namespace App\Support;

use App\Models\Album;
use App\Models\Photo;
use App\Storage\PreviewStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Items;

/** Albumo id => viršelio miniatiūros adresas arba null (D-123): albumų sąrašui ir viršutinės eilutės pasirinkimui. */
final class AlbumCovers
{
    public function __construct(private readonly PreviewStore $previews) {}

    /**
     * @param  Collection<int, Album>  $albums
     * @return Items<string, string|null>
     */
    public function urls(Collection $albums): Items
    {
        return Album::coversOf($albums)->map(
            fn (?Photo $photo) => $photo === null ? null : $this->previews->url($photo->variantKey('thumb')),
        );
    }
}
