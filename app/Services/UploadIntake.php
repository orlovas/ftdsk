<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Exceptions\AlbumBlocked;
use App\Exceptions\QuotaExceeded;
use App\Media\MediaRegistry;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Storage\OriginalStore;
use App\Support\Limits;
use App\Uploads\DeclaredFile;
use App\Uploads\Verdict;
use App\Zip\ArchiveNames;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Įkėlimo pradžia (D-026): ką iš nutempto aplanko reikia kelti, ar telpa į limitą,
 * ir pasirašytos nuorodos porcijomis.
 */
final class UploadIntake
{
    public function __construct(
        private readonly Quota $quota,
        private readonly PhotoTransitions $transitions,
        private readonly OriginalStore $originals,
        private readonly MediaRegistry $media,
    ) {}

    /**
     * Nieko nekeičia: pasako, kuriuos failus reikia kelti (D-075), ir ar jie telpa į limitą.
     *
     * @param  list<DeclaredFile>  $files
     * @return array{verdicts: list<Verdict>, quota: QuotaExceeded|null}
     *
     * @throws AlbumBlocked
     */
    public function plan(Album $album, array $files): array
    {
        if ($album->blocked_at !== null) {
            throw new AlbumBlocked;
        }

        $verdicts = $this->withNameChoices($album, $files, $this->verdicts($album, $files));

        try {
            $this->quota->assertUploadFits($album->account, $this->newBytes($verdicts));
        } catch (QuotaExceeded $e) {
            return ['verdicts' => $verdicts, 'quota' => $e];
        }

        return ['verdicts' => $verdicts, 'quota' => null];
    }

    /**
     * Sukuria nuotraukų eilutes būsenos „uploading“ ir išduoda joms pasirašytas nuorodas.
     * Jau pradėtam failui nauja eilutė nekuriama – tik pratęsiama nuoroda.
     *
     * @param  list<DeclaredFile>  $files
     * @param  bool  $replace  failas sąmoningai keičia to paties vardo nuotrauką (API): sutapęs dydis – ne „jau įkelta“
     * @return list<array{verdict: Verdict, photo: Photo|null, url: string|null}>
     *
     * @throws AlbumBlocked
     * @throws QuotaExceeded
     */
    public function open(Album $album, array $files, bool $replace = false): array
    {
        $expiresAt = Carbon::now()->addMinutes((int) config('ftdsk.upload.url_ttl_minutes'));

        return DB::transaction(function () use ($album, $files, $expiresAt, $replace): array {
            // Paskyros eilutė užrakinama, kad dvi vienalaikės porcijos kartu neperžengtų limito.
            $account = Account::query()->lockForUpdate()->findOrFail($album->account_id);
            // Po užrakto: galerija galėjo ką tik atsidurti šiukšlinėje arba būti užblokuota.
            $current = Album::query()->whereNull('trashed_at')->lockForUpdate()->findOrFail($album->id);

            if ($current->blocked_at !== null) {
                throw new AlbumBlocked;
            }

            $verdicts = $this->verdicts($album, $files, $replace);

            $this->quota->assertUploadFits($account, $this->newBytes($verdicts));

            $opened = [];

            foreach ($verdicts as $verdict) {
                if ($verdict->status !== Verdict::UPLOAD) {
                    $opened[] = ['verdict' => $verdict, 'photo' => null, 'url' => null];

                    continue;
                }

                $photo = $verdict->uploading === null
                    ? $this->transitions->startUpload($album, $verdict->file, $expiresAt)
                    : $this->transitions->extendUpload($verdict->uploading, $expiresAt);

                $opened[] = [
                    'verdict' => $verdict,
                    'photo' => $photo,
                    'url' => $this->originals->uploadUrl($photo->original_key, $verdict->file->size, $expiresAt),
                ];
            }

            return $opened;
        });
    }

    /**
     * @param  list<DeclaredFile>  $files
     * @return list<Verdict>
     */
    private function verdicts(Album $album, array $files, bool $replace = false): array
    {
        $accountMaxBytes = Limits::for($album->account)->maxFileBytes();
        $existing = $this->existingByName($album, $files);

        $verdicts = [];

        foreach ($files as $file) {
            $type = $this->media->forExtension($file->extension());

            if ($type === null) {
                $verdicts[] = Verdict::rejected($file, 'type');

                continue;
            }

            if ($file->size === 0) {
                $verdicts[] = Verdict::rejected($file, 'empty');

                continue;
            }

            if ($file->size > $type->fileLimit($accountMaxBytes)) {
                $verdicts[] = Verdict::rejected($file, 'size');

                continue;
            }

            $same = ($existing->get($file->name) ?? new Collection)
                ->whereStrict('bytes_declared', $file->size);

            $stored = $same->first(fn (Photo $photo) => $photo->status->isStored());

            if ($stored !== null && ! $replace) {
                $verdicts[] = Verdict::done($file, $stored);

                continue;
            }

            $verdicts[] = Verdict::upload($file, $same->first(fn (Photo $photo) => $photo->status === PhotoStatus::Uploading));
        }

        return $verdicts;
    }

    /**
     * D-357: failas, kurio vardu albume jau yra kitas (kitokio dydžio) failas. Jei anksčiau pasirinkta „palikti abi“,
     * tas pats failas atpažįstamas pagal numeruotą vardą ir dydį; kitaip siūlomas pirmas laisvas vardas.
     * Pakeitimo ši funkcija nedaro: jį, kaip ir iki šiol, atlieka PhotoTransitions priimant failą tuo pačiu vardu.
     *
     * @param  list<DeclaredFile>  $files
     * @param  list<Verdict>  $verdicts
     * @return list<Verdict>
     */
    private function withNameChoices(Album $album, array $files, array $verdicts): array
    {
        $existing = $this->existingByName($album, $files);
        // Vardai lyginami kaip ZIP viduje: be didžiųjų ir mažųjų raidžių skirtumo.
        $inAlbum = null;
        $reserved = [];

        foreach ($files as $file) {
            $reserved[mb_strtolower($file->name)] = true;
        }

        foreach ($verdicts as $index => $verdict) {
            if ($verdict->status !== Verdict::UPLOAD || $verdict->uploading !== null || ! $existing->has($verdict->file->name)) {
                continue;
            }

            $inAlbum ??= $this->livePhotos($album)
                ->get(['id', 'original_name', 'bytes_declared', 'status'])
                ->groupBy(fn (Photo $photo) => mb_strtolower($photo->original_name));

            // Pirma – ar tas pats failas jau yra bet kuriuo numeriu: tarpų gali likti ištrynus ar nepavykus įkėlimui.
            $zero = preg_quote(mb_strtolower(ArchiveNames::numbered($verdict->file->name, 0)), '/');
            $pattern = '/^'.str_replace('\(0\)', '\(\d+\)', $zero).'$/u';
            $same = $inAlbum->filter(fn (Collection $photos, string $key) => preg_match($pattern, $key) === 1)
                ->flatten(1)->whereStrict('bytes_declared', $verdict->file->size);

            if ($same->isNotEmpty()) {
                $stored = $same->first(fn (Photo $photo) => $photo->status->isStored());
                $verdicts[$index] = $stored !== null
                    ? Verdict::done($verdict->file, $stored)
                    : Verdict::resumeAs($verdict->file, $same->first());

                continue;
            }

            for ($number = 2; ; $number++) {
                $candidate = ArchiveNames::numbered($verdict->file->name, $number);
                $key = mb_strtolower($candidate);

                if (! $inAlbum->has($key) && ! isset($reserved[$key])) {
                    $reserved[$key] = true;
                    $verdicts[$index] = Verdict::collision($verdict->file, $candidate);

                    break;
                }
            }
        }

        return $verdicts;
    }

    /**
     * Neištrintos albumo nuotraukos, kurios dar keliamos arba jau priimtos.
     *
     * @return HasMany<Photo, Album>
     */
    private function livePhotos(Album $album): HasMany
    {
        return $album->photos()
            ->whereNull('deleted_at')
            ->whereIn('status', [PhotoStatus::Uploading, ...PhotoStatus::stored()]);
    }

    /**
     * Albumo nuotraukos, kurios dar keliamos arba jau priimtos, pagal failo vardą.
     *
     * @param  list<DeclaredFile>  $files
     * @return Collection<string, Collection<int, Photo>>
     */
    private function existingByName(Album $album, array $files): Collection
    {
        $photos = new Collection;

        foreach (array_chunk(array_map(fn (DeclaredFile $file) => $file->name, $files), 500) as $names) {
            $photos = $photos->concat($this->livePhotos($album)->whereIn('original_name', $names)->get());
        }

        return $photos->groupBy('original_name');
    }

    /**
     * @param  list<Verdict>  $verdicts
     */
    private function newBytes(array $verdicts): int
    {
        return array_sum(array_map(fn (Verdict $verdict) => $verdict->newBytes(), $verdicts));
    }
}
