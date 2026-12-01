<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use Illuminate\Support\Carbon;

/**
 * Vienintelė vieta, kur albumui dedamas published_at (D-074: galerija skelbiama pati).
 *
 * Skelbiamas baigtas (Album::settled) albumas, kuriame yra bent viena paruošta nuotrauka, ir tik paskyrai, kuri turi
 * adreso dalį ir el. paštą (D-073).
 */
final class AlbumPublisher
{
    /**
     * @return int kiek albumų paskelbta
     */
    public function publishFinished(?Account $account = null): int
    {
        $query = Album::query()
            ->whereNull('published_at')
            ->whereNull('trashed_at')
            ->whereHas('account', fn ($accounts) => $accounts->whereNotNull('slug')->whereNotNull('email'))
            ->whereHas('photos', fn ($photos) => $photos->whereNull('deleted_at')->where('status', PhotoStatus::Ready))
            ->settled();

        if ($account !== null) {
            $query->where('account_id', $account->id);
        }

        // Viena užklausa: published_at jau yra sąlygoje, todėl pirmas paskelbimo laikas niekada nekeičiamas.
        return $query->update(['published_at' => Carbon::now()]);
    }
}
