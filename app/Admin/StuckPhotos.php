<?php

namespace App\Admin;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * „Užstrigusių“ nuotraukų sąlyga (C3 ir E1): uploading su pasibaigusiu įkėlimo laiku arba processing
 * ilgiau nei ftdsk.processing.stuck_after_minutes pagal updated_at; deleted_at pažymėtos neužstringa.
 */
final class StuckPhotos
{
    /**
     * @param  Builder<Photo>  $query
     * @return Builder<Photo>
     */
    public static function apply(Builder $query): Builder
    {
        $minutes = (int) config('ftdsk.processing.stuck_after_minutes');
        $now = Carbon::now();

        return $query->whereNull('deleted_at')->where(function (Builder $inner) use ($minutes, $now): void {
            $inner->where(fn (Builder $q) => $q->where('status', PhotoStatus::Uploading)->where('upload_expires_at', '<=', $now))
                ->orWhere(fn (Builder $q) => $q->where('status', PhotoStatus::Processing)->where('updated_at', '<=', $now->copy()->subMinutes($minutes)));
        });
    }
}
