<?php

namespace App\Services;

<<<<<<< HEAD
use App\Exceptions\GuestListRefused;
use App\Jobs\SendGuestListSubmitted;
=======
use App\Enums\PhotoStatus;
>>>>>>> claude/favorites-marks
use App\Models\Album;
use App\Models\Guest;
use App\Models\Photo;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vienintelė vieta, kuri rašo svečių širdeles (guest_marks) ir pateikia ar vėl atveria jų sąrašą. Ar svečias gali žymėti,
 * patikrina kviečiantysis. Svečio keitimai eina po vieną: užrakinama jo eilutė, todėl du prašymai kartu neviršija ribos ir
 * nepakeičia jau pateikto sąrašo.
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
     *
     * @throws GuestListRefused
     */
    public function mark(Guest $guest, string $photoId): bool
    {
        return $this->change($guest, function (Guest $locked) use ($photoId): bool {
            // Dalijamas nuotraukos užraktas: kitaip tuo pačiu metu keičiamas failas paliktų širdelę ant senos versijos.
            if ($locked->album->visiblePhotos()->whereKey($photoId)->sharedLock()->first() === null) {
                return false;
            }

            if ($locked->pick_limit !== null && $this->count($locked) >= $locked->pick_limit
                && ! $locked->marked()->whereKey($photoId)->exists()) {
                throw new GuestListRefused('limit_reached');
            }

            DB::table('guest_marks')->insertOrIgnore(['guest_id' => $locked->id, 'photo_id' => $photoId, 'created_at' => Carbon::now()]);

            return true;
        });
    }

    /** @throws GuestListRefused */
    public function unmark(Guest $guest, string $photoId): void
    {
        $this->change($guest, function (Guest $locked) use ($photoId): void {
            DB::table('guest_marks')->where('guest_id', $locked->id)->where('photo_id', $photoId)->delete();
        });
    }

    /**
     * „Pateikti“ (F2, F3): sąrašas užsidaro ir fotografui išsiunčiamas laiškas. Tik sąrašui, kuriam fotografas nurodė N.
     *
     * @throws GuestListRefused
     */
    public function submit(Guest $guest): void
    {
        $this->change($guest, function (Guest $locked): void {
            if ($locked->pick_limit === null) {
                throw new GuestListRefused('no_list');
            }

            $count = $this->count($locked);

            // Daugiau už ribą gali likti, kai ištrinta nuotrauka atkuriama.
            if ($count === 0 || $count > $locked->pick_limit) {
                throw new GuestListRefused($count === 0 ? 'nothing_marked' : 'limit_reached');
            }

            $locked->forceFill(['submitted_at' => Carbon::now()])->save();
            SendGuestListSubmitted::dispatch($locked->id)->afterCommit();
        });
    }

    /** „Leisti keisti“ (F2): tik fotografo veiksmas. */
    public function reopen(Guest $guest): void
    {
        DB::transaction(function () use ($guest): void {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->submitted_at !== null) {
                $locked->forceFill(['submitted_at' => null, 'reopened_at' => Carbon::now()])->save();
            }
        });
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

    /**
     * @template T
     *
     * @param  Closure(Guest): T  $change
     * @return T
     */
    private function change(Guest $guest, Closure $change): mixed
    {
        return DB::transaction(function () use ($guest, $change): mixed {
            // „no key“: keičiamo failo širdelių perkėlimas, rašydamas guest_marks, šios eilutės neturi laukti (deadlock).
            $locked = Guest::query()->lock('for no key update')->findOrFail($guest->id);

            if ($locked->submitted_at !== null) {
                throw new GuestListRefused('list_submitted');
            }

            return $change($locked);
        });
    }
}
