<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Prisijungimo raktas (įrenginys, Lightroom tokenas) nustoja galioti, kai nenaudojamas ftdsk.device.idle_days dienų.
 * Vienintelė šios taisyklės vieta; ja remiasi abiejų modelių scope „active“.
 */
trait ExpiresWhenIdle
{
    /**
     * Naudotas per paskutines ftdsk.device.idle_days dienų; nė karto nenaudotas skaičiuojamas nuo sukūrimo.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    protected function whereUsedRecently(Builder $query, string $usedAt): void
    {
        $since = Carbon::now()->subDays((int) config('ftdsk.device.idle_days'));

        $query->where($usedAt, '>', $since)
            ->orWhere(fn (Builder $never) => $never->whereNull($usedAt)->where('created_at', '>', $since));
    }
}
