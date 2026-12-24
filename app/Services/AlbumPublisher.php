<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Jobs\PrepareShareImages;
use App\Models\Account;
use App\Models\Album;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kur albumui dedamas published_at (D-074: galerija skelbiama pati).
 *
 * Skelbiamas baigtas (Album::settled) albumas, kuriame yra bent viena paruošta nuotrauka, ir tik paskyrai, kuri turi
 * adreso dalį ir el. paštą (D-073). Paskelbimas vyksta paskyros eilutės užraktu: tą pačią eilutę užrakina SlugChanger
 * (D-346), todėl adresas negali pasikeisti tuo metu, kai galerija skelbiama.
 */
final class AlbumPublisher
{
    /**
     * @return int kiek albumų paskelbta
     */
    public function publishFinished(?Account $account = null): int
    {
        $published = 0;

        foreach ($this->candidates($account)->distinct()->pluck('account_id') as $accountId) {
            $published += DB::transaction(function () use ($accountId): int {
                Account::query()->whereKey($accountId)->lockForUpdate()->first();

                // Viena užklausa: published_at jau yra sąlygoje, todėl pirmas paskelbimo laikas niekada nekeičiamas.
                $now = Carbon::now();
                $count = $this->candidates(null)->where('account_id', $accountId)->update(['published_at' => $now]);

                // Nuorodą fotografas siunčia iškart po paskelbimo: paveikslas statomas nelaukiant tvarkaraščio.
                // Paskyra užrakinta, todėl šiuo laiku paskelbtos yra būtent ką tik pakeistos.
                foreach ($count === 0 ? [] : Album::query()->where('account_id', $accountId)->where('published_at', $now)->pluck('id') as $id) {
                    PrepareShareImages::dispatch((string) $id)->afterCommit();
                }

                return $count;
            });
        }

        return $published;
    }

    /**
     * @return Builder<Album>
     */
    private function candidates(?Account $account): Builder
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

        return $query;
    }
}
