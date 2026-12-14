<?php

namespace App\Services;

use App\Models\Guest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kuri rašo svečių širdeles (guest_marks). Ar nuotrauka matoma ir ar svečias gali žymėti, patikrina
 * kviečiantysis.
 */
final class GuestMarks
{
    /**
     * Pažymėtos ir neištrintos: ištrinta iš sąrašo dingsta, atkurta grįžta (F6).
     *
     * @return list<string>
     */
    public function ids(Guest $guest): array
    {
        return array_values($guest->marked()->whereNull('photos.deleted_at')->orderBy('photos.uploaded_seq')->pluck('photos.id')->all());
    }

    public function count(Guest $guest): int
    {
        return $guest->marked()->whereNull('photos.deleted_at')->count();
    }

    public function mark(Guest $guest, string $photoId): void
    {
        DB::table('guest_marks')->insertOrIgnore(['guest_id' => $guest->id, 'photo_id' => $photoId, 'created_at' => Carbon::now()]);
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
}
