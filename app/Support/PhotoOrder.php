<?php

namespace App\Support;

use App\Models\Photo;
use Illuminate\Support\Collection;

/**
 * Nuotraukų tvarka galerijoje (D-367): „time“ – pagal fotografavimo laiką, be laiko einančios po jų pagal vardą;
 * „name“ – pagal vardą natūralia tvarka („IMG_2“ prieš „IMG_10“). Rikiuojama PHP, nes natūralios tvarkos SQL
 * nemoka. Įkėlimo tvarka (uploaded_seq) ir ZIP nesikeičia.
 */
final class PhotoOrder
{
    public const TIME = 'time';

    public const NAME = 'name';

    /** @var list<string> */
    public const MODES = [self::TIME, self::NAME];

    /**
     * @param  Collection<int, Photo>  $photos
     * @return Collection<int, Photo>
     */
    public static function sort(Collection $photos, string $mode): Collection
    {
        return $photos->sort(fn (Photo $a, Photo $b) => ($mode === self::TIME ? self::byTime($a, $b) : 0)
            ?: NaturalOrder::compare($a->original_name, $b->original_name)
            ?: $a->uploaded_seq <=> $b->uploaded_seq)->values();
    }

    private static function byTime(Photo $a, Photo $b): int
    {
        return [$a->taken_at === null, $a->taken_at?->getTimestamp()] <=> [$b->taken_at === null, $b->taken_at?->getTimestamp()];
    }
}
