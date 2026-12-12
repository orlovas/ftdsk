<?php

namespace App\Support;

use App\Models\Photo;
use Illuminate\Support\Collection;

/**
 * Nuotraukų tvarka galerijoje (D-367): „time“ – pagal fotografavimo laiką, be laiko einančios po jų pagal vardą;
 * „name“ – pagal vardą natūralia tvarka („IMG_2“ prieš „IMG_10“); „manual“ – pagal fotografo duotą vietą
 * (photos.position), o be vietos (įkelta vėliau, D-370) – po jų, pagal laiką. Rikiuojama PHP, nes natūralios tvarkos SQL
 * nemoka. Įkėlimo tvarka (uploaded_seq) ir ZIP nesikeičia.
 */
final class PhotoOrder
{
    public const TIME = 'time';

    public const NAME = 'name';

    public const MANUAL = 'manual';

    /** @var list<string> */
    public const MODES = [self::TIME, self::NAME, self::MANUAL];

    /**
     * @param  Collection<int, Photo>  $photos
     * @return Collection<int, Photo>
     */
    public static function sort(Collection $photos, string $mode): Collection
    {
        return $photos->sort(fn (Photo $a, Photo $b) => ($mode === self::MANUAL ? self::byPosition($a, $b) : 0)
            ?: ($mode === self::NAME ? 0 : self::byTime($a, $b))
            ?: NaturalOrder::compare($a->original_name, $b->original_name)
            ?: $a->uploaded_seq <=> $b->uploaded_seq)->values();
    }

    private static function byPosition(Photo $a, Photo $b): int
    {
        return [$a->position === null, $a->position] <=> [$b->position === null, $b->position];
    }

    private static function byTime(Photo $a, Photo $b): int
    {
        return [$a->taken_at === null, $a->taken_at?->getTimestamp()] <=> [$b->taken_at === null, $b->taken_at?->getTimestamp()];
    }
}
