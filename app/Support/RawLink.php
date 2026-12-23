<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Album;

/**
 * Ar fotografui rodyti albumo RAW puslapį: tik ftdsk+, o pasibaigus planui – kol dar yra failų. Įkėlimo ir albumo ekranams.
 */
final class RawLink
{
    public static function of(Album $album, Account $account): ?string
    {
        return Limits::for($account)->rawQuotaBytes() > 0 || $album->rawFiles()->whereNull('purged_at')->exists()
            ? route('app.albums.raw', ['album' => $album->id])
            : null;
    }
}
