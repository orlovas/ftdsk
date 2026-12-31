<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Models\Photo;
use App\Models\RawFile;
use App\Models\ZipPart;
use App\Storage\ArchiveStore;
use App\Storage\ArchiveStoreUnavailable;
use App\Storage\OriginalStore;
use App\Storage\PreviewStore;
use App\Zip\ZipPartTransitions;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Vienintelė vieta, kuri fiziškai trina objektus iš saugyklų (D-358, D-364; 2 invarianto išimtis).
 *
 * Trinama tik tai, kas šiukšlinėje išbuvo trash.days ir dar purge_grace_minutes (Photo::dueForPurge), ir RAW, kurių
 * terminas po ftdsk+ praėjo (RawTransitions::expired); operatoriaus užblokuotos galerijos neliečiamos. Nuotrauka pažymima purged_at tik po to, kai ištrinti visi jos objektai: peržiūros,
 * originalas, antra kopija ir albumo ZIP dalys, kuriose ji galėjo būti; RAW failas – tik objektas saugykloje. Bet kuri
 * klaida palieka juos kitam kartui.
 * Eilutės duomenų bazėje lieka.
 *
 * Trečia išimtis (D-502): eksporto duomenų failas („e/“, jame svečių el. paštai), kai baigėsi jo nuorodos. Yra tik originalų
 * saugykloje. Nuo šiukšlinės jungiklio nepriklauso, nes nuotraukų neliečia ir eksportą galima paruošti iš naujo.
 */
final class TrashPurger
{
    /** Tiek klaidų iš eilės – saugykla neveikia, likusios lauks kito karto. */
    private const MAX_CONSECUTIVE_FAILURES = 5;

    private int $failures = 0;

    private int $consecutive = 0;

    public function __construct(
        private readonly OriginalStore $originals,
        private readonly PreviewStore $previews,
        private readonly PhotoTransitions $transitions,
        private readonly AlbumTrash $albums,
        private readonly ZipPartTransitions $parts,
        private readonly RawTransitions $raw,
        private readonly AccountExports $exports,
    ) {}

    /**
     * Ką trintų: skaičiai be jokių pakeitimų.
     *
     * @return array{photos: int, raw: int, albums: int, dumps: int, exports: int}
     */
    public function pending(): array
    {
        return [
            'photos' => Photo::query()->dueForPurge()->count(),
            'raw' => RawFile::query()->dueForPurge()->count() + $this->raw->expired()->count(),
            'albums' => $this->dueAlbums()->count(),
            'dumps' => count($this->expiredDumps()),
            'exports' => $this->exports->expired()->count(),
        ];
    }

    /**
     * @return array{photos: int, raw: int, albums: int, dumps: int, failed: int}
     */
    public function purge(): array
    {
        $this->failures = $this->consecutive = 0;
        $albums = $this->dueAlbums();
        // Pirma duomenų bazės kopijos: nuotraukų klaidos jų neturi stabdyti.
        $dumps = $this->purgeDumps();
        $this->consecutive = 0;

        // Įkėlimas, prasidėjęs perkėlimo akimirką, galėjo palikti nuotrauką be deleted_at.
        foreach ($albums as $album) {
            $this->transitions->deleteWithAlbum($album, $album->trashed_at ?? Carbon::now());
            $this->raw->deleteWithAlbum($album, $album->trashed_at ?? Carbon::now());
        }

        $photos = 0;

        // Tvarka atsitiktinė: sustabdžius po klaidų iš eilės, nuolat krentantys objektai kitą kartą neužstos likusių.
        foreach (Photo::query()->dueForPurge()->distinct()->pluck('album_id')->shuffle() as $albumId) {
            if ($this->stopped()) {
                break;
            }

            $photos += $this->purgeAlbumPhotos((string) $albumId);
        }

        // Nuotraukų klaidos (pvz., antros saugyklos) neturi stabdyti RAW, kuriems jos nereikia.
        $this->consecutive = 0;
        $raw = $this->purgeRaw();
        $done = 0;

        foreach ($albums as $album) {
            if (! $this->stopped() && ! $album->photos()->whereNull('purged_at')->exists()
                && ! $album->rawFiles()->whereNull('purged_at')->exists()) {
                $done += (int) $this->attempt('album '.$album->id, function () use ($album): void {
                    $this->eraseZips($album->id, Carbon::now());
                    $this->albums->markPurged($album);
                });
            }
        }

        return ['photos' => $photos, 'raw' => $raw, 'albums' => $done, 'dumps' => $dumps, 'failed' => $this->failures];
    }

    /**
     * RAW turi tik vieną objektą: nei peržiūrų, nei antros kopijos, nei ZIP. Dvi priežastys: šiukšlinės terminas ir
     * terminas po ftdsk+ (D-354).
     */
    private function purgeRaw(): int
    {
        $trashed = $this->eraseEach(RawFile::query()->dueForPurge(), function (RawFile $raw): bool {
            $this->originals->erase($raw->original_key);
            $this->raw->markPurged($raw);

            return true;
        });

        if (! (bool) config('ftdsk.raw.expiry_purge_enabled')) {
            return $trashed;
        }

        return $trashed + $this->eraseEach($this->raw->expired(), fn (RawFile $raw): bool => $this->raw
            ->eraseExpired($raw, fn (RawFile $locked) => $this->originals->erase($locked->original_key)));
    }

    /**
     * @param  Builder<RawFile>  $due
     * @param  Closure(RawFile): bool  $erase
     * @return int kiek ištrinta
     */
    private function eraseEach(Builder $due, Closure $erase): int
    {
        $purged = 0;

        // Tvarka atsitiktinė, kaip nuotraukų: nuolat krentantys objektai neužstoja likusių.
        foreach ((clone $due)->pluck('id')->shuffle()->chunk(500) as $ids) {
            foreach ((clone $due)->whereIn('id', $ids)->get() as $raw) {
                if ($this->stopped()) {
                    return $purged;
                }

                $this->attempt('raw '.$raw->id, function () use ($raw, $erase, &$purged): void {
                    $purged += (int) $erase($raw);
                });
            }
        }

        return $purged;
    }

    /**
     * Tik duomenų bazės kopijos (D-365): jų senėjimas nepriklauso nuo šiukšlinės trynimo jungiklio.
     *
     * @return array{dumps: int, failed: int}
     */
    public function rotateDumps(): array
    {
        $this->failures = $this->consecutive = 0;

        return ['dumps' => $this->purgeDumps(), 'failed' => $this->failures];
    }

    /**
     * Pasibaigusių eksportų duomenų failai (D-502). ZIP dalių neliečia: jas siunčiasi svečiai. Raktas nuimamas tik ištrynus,
     * todėl po klaidos failas lieka kitam kartui.
     *
     * @return array{exports: int, failed: int}
     */
    public function purgeExports(): array
    {
        $this->failures = $this->consecutive = 0;
        $erased = 0;

        // Tvarka atsitiktinė, kaip nuotraukų: nuolat krentantys objektai neužstoja likusių.
        foreach ($this->exports->expired()->get()->shuffle() as $export) {
            if ($this->stopped()) {
                break;
            }

            $erased += (int) $this->attempt('export '.$export->id, function () use ($export): void {
                $key = (string) $export->manifest_key;

                // Trynimas negrįžtamas: sugadinta eilutė neturi kainuoti originalo ar ZIP dalies.
                if (! str_starts_with($key, 'e/')) {
                    throw new RuntimeException('Not an export data file: '.$key);
                }

                $this->originals->erase($key);
                $this->exports->forgetFile($export);
            });
        }

        return ['exports' => $erased, 'failed' => $this->failures];
    }

    private function purgeDumps(): int
    {
        if ($this->stopped()) {
            return 0;
        }

        try {
            $keys = $this->expiredDumps();
        } catch (ArchiveStoreUnavailable $exception) {
            Log::error('Listing database dumps failed.', ['error' => $exception->getMessage()]);
            $this->failures++;

            return 0;
        }

        $erased = 0;

        foreach ($keys as $key) {
            $erased += (int) $this->attempt('dump '.$key, fn () => $this->archive()?->erase($key));
        }

        return $erased;
    }

    private function purgeAlbumPhotos(string $albumId): int
    {
        $due = Photo::query()->dueForPurge()->where('album_id', $albumId)->get()->shuffle();
        $latest = $due->max('deleted_at');

        // Pirma ZIP: kol jose yra bent vienos nuotraukos baitai, nė viena nežymima ištrinta.
        if ($latest === null || ! $this->attempt('zip '.$albumId, fn () => $this->eraseZips($albumId, $latest, $due))) {
            return 0;
        }

        $purged = 0;

        foreach ($due as $photo) {
            if ($this->stopped()) {
                break;
            }

            $purged += (int) $this->attempt('photo '.$photo->id, function () use ($photo): void {
                $this->erasePhoto($photo);
                $this->transitions->markPurged($photo);
            });
        }

        return $purged;
    }

    private function erasePhoto(Photo $photo): void
    {
        $this->previews->erasePhoto($photo->album_id, $photo->id);

        $this->originals->erase($photo->original_key);

        $archive = $this->archive();

        if ($archive === null && $photo->archived_at !== null) {
            throw new RuntimeException('A second copy exists, but ftdsk.archive.host is not set.');
        }

        $archive?->erase($photo->original_key);
    }

    /**
     * ZIP dalys, sudarytos iki trynimo, gali turėti ištrintos nuotraukos baitus. Objektas ištrinamas, o eilutė tampa
     * „stale“: sulyginimas dalį sudarys iš naujo iš to, kas liko albume.
     *
     * Dalis liečiama tik tada, kai jos įkėlimo numerių ruožas (first_seq–last_seq) apima kurią nors iš $photos. Už
     * ruožo tie patys baitai gali likti tik tada, kai dalis perstatyta su tokiu pat failu (tas pats vardas ir turinys):
     * ją ištrins to antrojo failo valymas. Be $photos (ištrinta visa galerija) – visos.
     *
     * @param  Collection<int, Photo>|null  $photos
     */
    private function eraseZips(string $albumId, Carbon $builtBefore, ?Collection $photos = null): void
    {
        // Albumo užraktas, kaip ZipReconciler: kol objektai trinami, jis negali dalies grąžinti į statymą.
        DB::transaction(function () use ($albumId, $builtBefore, $photos): void {
            Album::query()->lock('for no key update')->find($albumId);
            $this->eraseZipObjects($albumId, $builtBefore, $photos);
        });
    }

    /**
     * @param  Collection<int, Photo>|null  $photos
     */
    private function eraseZipObjects(string $albumId, Carbon $builtBefore, ?Collection $photos): void
    {
        $built = ZipPart::query()->where('album_id', $albumId)->where('created_at', '<=', $builtBefore)->get();

        if ($photos !== null) {
            // Į ZIP patenka tik „ready“ (Album::visiblePhotos): neapdorota ar netinkama dalių neliečia.
            $built = $built->filter(fn (ZipPart $part): bool => $photos->contains(
                fn (Photo $photo): bool => $photo->status === PhotoStatus::Ready && $photo->uploaded_seq !== null
                    && $photo->uploaded_seq >= $part->first_seq && $photo->uploaded_seq <= $part->last_seq,
            ));
        }

        // Raktas bendras kelioms eilutėms (kitos epochos): „stale“ tampa visos, rodančios į trinamą objektą.
        $keys = $built->pluck('key')->unique()->values();

        foreach (ZipPart::query()->where('album_id', $albumId)->whereIn('key', $keys)->get() as $part) {
            // Būsena keičiama prieš trynimą: svečiui nebeduodama nuoroda į dingstantį objektą.
            $this->parts->markStale($part);
        }

        foreach ($keys as $key) {
            $this->originals->erase((string) $key);
        }
    }

    /** @return Collection<int, Album> */
    private function dueAlbums(): Collection
    {
        return Album::query()->whereNull('purged_at')->whereNull('blocked_at')
            ->where('trashed_at', '<=', Photo::purgeBefore())->get();
    }

    /**
     * Duomenų bazės iškrovos, senesnės nei dump_days (D-365), išskyrus naujausią.
     *
     * @return list<string>
     */
    private function expiredDumps(): array
    {
        $archive = $this->archive();

        if ($archive === null) {
            return [];
        }

        $directory = (string) config('ftdsk.database_dump.directory');
        $complete = array_values(array_filter(
            $archive->files($directory),
            fn (string $key): bool => preg_match('/ftdsk-\d{8}T\d{6}Z\.dump\.age$/', $key) === 1,
        ));
        sort($complete);
        array_pop($complete);

        // Nepavykusių iškrovų *.part turi tuos pačius duomenis, o files() jų nerodo. Naujausios kopijos jie nepakeičia,
        // todėl trinami pagal tą patį terminą visi.
        $keys = [...$complete, ...array_column($archive->partialFiles($directory), 'path')];

        // Diena atsargos: trinama kartą per parą, o riba – „ne ilgiau“.
        $before = Carbon::now('UTC')->subDays((int) config('ftdsk.trash.dump_days') - 1)->format('Ymd\THis\Z');

        return array_values(array_filter(
            $keys,
            fn (string $key): bool => preg_match('/ftdsk-(\d{8}T\d{6}Z)\.dump\.age(\.\w+\.part)?$/', $key, $match) === 1
                && $match[1] <= $before,
        ));
    }

    /** Antra saugykla – tik kai sukonfigūruota (vietoje jos gali nebūti). */
    private function archive(): ?ArchiveStore
    {
        return blank(config('ftdsk.archive.host')) ? null : app(ArchiveStore::class);
    }

    private function attempt(string $what, callable $erase): bool
    {
        try {
            $erase();
        } catch (Throwable $exception) {
            Log::error('Erasing failed.', ['what' => $what, 'error' => $exception->getMessage()]);
            $this->failures++;
            $this->consecutive++;

            return false;
        }

        $this->consecutive = 0;

        return true;
    }

    private function stopped(): bool
    {
        return $this->consecutive >= self::MAX_CONSECUTIVE_FAILURES;
    }
}
