<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use Illuminate\Support\Carbon;

/**
 * Vienintelė vieta, kur albumui dedamas published_at (D-074: galerija skelbiama pati).
 *
 * Serveris nežino, kada naršyklė baigė siųsti: eilutės kuriamos porcijomis, todėl tarp porcijų „keliama“ ir
 * „apdorojama“ gali nebūti nė vienos. Todėl albumas laikomas baigtu, kai nėra keliamų ir apdorojamų nuotraukų, yra
 * bent viena paruošta ir ilgiau nei ftdsk.publication.quiet_minutes niekas nesikeitė. Skelbti galima tik paskyrai,
 * kuri turi adreso dalį ir el. paštą (D-073).
 */
final class AlbumPublisher
{
    /**
     * @return int kiek albumų paskelbta
     */
    public function publishFinished(?Account $account = null): int
    {
        $now = Carbon::now();
        $quietSince = $now->copy()->subMinutes((int) config('ftdsk.publication.quiet_minutes'));

        $query = Album::query()
            ->whereNull('published_at')
            ->whereNull('trashed_at')
            ->whereHas('account', fn ($accounts) => $accounts->whereNotNull('slug')->whereNotNull('email'))
            ->whereHas('photos', fn ($photos) => $photos->whereNull('deleted_at')->where('status', PhotoStatus::Ready))
            ->whereDoesntHave('photos', fn ($photos) => $photos->whereNull('deleted_at')
                ->whereIn('status', [PhotoStatus::Uploading, PhotoStatus::Processing]))
            // Čia ir pažymėtos deleted_at nuotraukos: jas pakeitus (D-128) updated_at taip pat keičiasi.
            ->whereDoesntHave('photos', fn ($photos) => $photos->where('updated_at', '>', $quietSince));

        if ($account !== null) {
            $query->where('account_id', $account->id);
        }

        // Viena užklausa: published_at jau yra sąlygoje, todėl pirmas paskelbimo laikas niekada nekeičiamas.
        return $query->update(['published_at' => $now]);
    }
}
