<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Models\Guest;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kuri rašo svečių širdeles (guest_marks). Ar svečias gali žymėti, patikrina kviečiantysis.
 */
final class GuestMarks
{
    /**
     * Pažymėtos ir galerijoje matomos: ištrinta iš sąrašo dingsta, atkurta grįžta (F6); pakeistas failas, kol jis
     * apdorojamas ar jei apdoroti nepavyko, nerodomas.
     *
     * @return list<string>
     */
    public function ids(Guest $guest): array
    {
        return array_values($this->visible($guest)->pluck('id')->all());
    }

    /**
     * Kiek širdelių galioja: neištrintų ir priimtų failų. Pakeistas failas, kol apdorojamas, vietą ribos viduje
     * išlaiko, o nepavykęs apdoroti – ne (jo nuimti svečias negalėtų).
     */
    public function count(Guest $guest): int
    {
        return $guest->marked()->whereNull('photos.deleted_at')->whereIn('photos.status', PhotoStatus::stored())->count();
    }

    /**
     * @return bool false – tokios nuotraukos svečias šioje galerijoje nemato
     */
    public function mark(Guest $guest, string $photoId): bool
    {
        return DB::transaction(function () use ($guest, $photoId): bool {
            // Dalijamas nuotraukos užraktas: kitaip tuo pačiu metu keičiamas failas paliktų širdelę ant senos versijos.
            if ($guest->album->visiblePhotos()->whereKey($photoId)->sharedLock()->first() === null) {
                return false;
            }

            DB::table('guest_marks')->insertOrIgnore(['guest_id' => $guest->id, 'photo_id' => $photoId, 'created_at' => Carbon::now()]);

            return true;
        });
    }

    public function unmark(Guest $guest, string $photoId): void
    {
        DB::table('guest_marks')->where('guest_id', $guest->id)->where('photo_id', $photoId)->delete();
    }

    /**
     * Failą pakeitus, širdelės pereina į naują eilutę (F6).
     *
     * @param  array<int, mixed>  $from  pakeistų nuotraukų id
     */
    public function transfer(array $from, string $to): void
    {
        $marks = DB::table('guest_marks')->whereIn('photo_id', $from)->get(['guest_id', 'created_at']);

        DB::table('guest_marks')->insertOrIgnore($marks->unique('guest_id')
            ->map(fn (object $mark): array => ['guest_id' => $mark->guest_id, 'photo_id' => $to, 'created_at' => $mark->created_at])
            ->values()->all());
        DB::table('guest_marks')->whereIn('photo_id', $from)->delete();
    }

    /**
     * @return HasMany<Photo, Album>
     */
    private function visible(Guest $guest): HasMany
    {
        return $guest->album->visiblePhotos()
            ->whereIn('id', DB::table('guest_marks')->select('photo_id')->where('guest_id', $guest->id));
    }
}
