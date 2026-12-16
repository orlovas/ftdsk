<?php

namespace App\Services;

use App\Exceptions\QuotaExceeded;
use App\Models\Account;
use App\Models\Album;
use App\Models\Guest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Galerija į šiukšlinę ir atgal (F3, D-358). Vienintelė vieta, kuri rašo albums.trashed_at; nuotraukas žymi
 * PhotoTransitions, RAW – RawTransitions. Į šiukšlinę perkelta galerija iškart neberodoma niekam: skelbimas, ZIP ir fotografo ekranai ją
 * praleidžia pagal trashed_at. Saugykloje čia niekas netrinama.
 */
final class AlbumTrash
{
    public function __construct(private readonly PhotoTransitions $transitions, private readonly RawTransitions $raw) {}

    /** Kartoti saugu: jau perkeltos galerijos laikas nekeičiamas. */
    public function trash(Album $album): void
    {
        DB::transaction(function () use ($album): void {
            $locked = $this->lock($album);

            if ($locked->trashed_at !== null) {
                return;
            }

            // Be mikrosekundžių: tas pats laikas rašomas į albumą ir nuotraukas, pagal jį jos grąžinamos.
            $at = Carbon::now()->startOfSecond();
            $locked->trashed_at = $at;
            $locked->save();

            $this->transitions->deleteWithAlbum($locked, $at);
            $this->raw->deleteWithAlbum($locked, $at);
        });
    }

    /**
     * @return bool false – galerija nebe šiukšlinėje (pasibaigė terminas arba jau grąžinta)
     *
     * @throws QuotaExceeded kai jos nuotraukos netelpa į limitą: nieko nekeičiama
     */
    public function restore(Album $album): bool
    {
        return DB::transaction(function () use ($album): bool {
            $locked = $this->lock($album);

            if ($locked->trashed_at === null || ! Album::query()->inTrash()->whereKey($locked->id)->exists()) {
                return false;
            }

            $this->transitions->restoreWithAlbum($locked, $locked->trashed_at);
            $this->raw->restoreWithAlbum($locked, $locked->trashed_at);
            $locked->trashed_at = null;
            $locked->save();

            return true;
        });
    }

    /**
     * Visi galerijos objektai ištrinti (TrashPurger): atkurti nebėra ko. Kartu ištrinami svečių el. paštai, jų
     * širdelės ir atsisiuntimų žurnalas (D-282: saugoma, kol gyvena galerija).
     */
    public function markPurged(Album $album): void
    {
        DB::transaction(function () use ($album): void {
            $marked = Album::query()->whereKey($album->id)->whereNotNull('trashed_at')->toBase()->update(['purged_at' => Carbon::now()]);

            if ($marked === 1) {
                Guest::query()->where('album_id', $album->id)->delete();
            }
        });
    }

    /** Ta pati eilių tvarka kaip visur: pirma paskyra, paskui albumas. */
    private function lock(Album $album): Album
    {
        Account::query()->lockForUpdate()->findOrFail($album->account_id);

        return Album::query()->lockForUpdate()->findOrFail($album->id);
    }
}
