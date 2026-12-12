<?php

namespace App\Services;

use App\Exceptions\QuotaExceeded;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Storage\OriginalStore;
use App\Uploads\DeclaredFile;
use App\Uploads\RawVerdict;
use App\Uploads\Verdict;
use App\Zip\ArchiveNames;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * RAW įkėlimo pradžia (D-352, D-353): kuriuos failus priimti, ar telpa į RAW limitą, ir pasirašytos nuorodos porcijomis.
 * Tas pats vardas ir dydis – tas pats failas; vardas tas pats, o dydis kitas – „(2)“ (dviejų kamerų numeriai sutampa).
 */
final class RawIntake
{
    public function __construct(
        private readonly Quota $quota,
        private readonly RawTransitions $transitions,
        private readonly OriginalStore $originals,
    ) {}

    /**
     * Nieko nekeičia.
     *
     * @param  list<DeclaredFile>  $files
     * @return array{verdicts: list<RawVerdict>, quota: QuotaExceeded|null}
     */
    public function plan(Album $album, array $files): array
    {
        $verdicts = $this->verdicts($album, $files);

        try {
            $this->quota->assertRawFits($album->account, $this->newBytes($verdicts));
        } catch (QuotaExceeded $e) {
            return ['verdicts' => $verdicts, 'quota' => $e];
        }

        return ['verdicts' => $verdicts, 'quota' => null];
    }

    /**
     * @param  list<DeclaredFile>  $files
     * @return list<array{verdict: RawVerdict, raw: RawFile|null, url: string|null}>
     *
     * @throws QuotaExceeded
     */
    public function open(Album $album, array $files): array
    {
        $expiresAt = Carbon::now()->addMinutes((int) config('ftdsk.raw.url_ttl_minutes'));

        return DB::transaction(function () use ($album, $files, $expiresAt): array {
            // Kaip UploadIntake::open: paskyros eilutė užrakinama, kad dvi porcijos kartu neperžengtų limito.
            $account = Account::query()->lockForUpdate()->findOrFail($album->account_id);
            Album::query()->whereNull('trashed_at')->findOrFail($album->id);

            $verdicts = $this->verdicts($album, $files);
            $this->quota->assertRawFits($account, $this->newBytes($verdicts));

            $opened = [];

            foreach ($verdicts as $verdict) {
                if ($verdict->status !== Verdict::UPLOAD) {
                    $opened[] = ['verdict' => $verdict, 'raw' => null, 'url' => null];

                    continue;
                }

                $raw = $verdict->uploading === null
                    ? $this->transitions->startUpload($album, $verdict->storedName, $verdict->file->size, $expiresAt)
                    : $this->transitions->extendUpload($verdict->uploading, $expiresAt);

                $opened[] = [
                    'verdict' => $verdict,
                    'raw' => $raw,
                    'url' => $this->originals->uploadUrl($raw->original_key, $verdict->file->size, $expiresAt),
                ];
            }

            return $opened;
        });
    }

    /**
     * @param  list<DeclaredFile>  $files
     * @return list<RawVerdict>
     */
    private function verdicts(Album $album, array $files): array
    {
        [$existing, $numbered] = $this->index($album);
        $declared = array_fill_keys(array_map(fn (DeclaredFile $file) => mb_strtolower($file->name), $files), true);
        $taken = [];
        $verdicts = [];

        foreach ($files as $file) {
            $reason = $this->refusal($file);

            if ($reason !== null) {
                $verdicts[] = new RawVerdict($file, Verdict::REJECTED, $reason);

                continue;
            }

            // Tuo pačiu vardu arba jo numeruotu variantu („IMG (2).CR3“), to paties dydžio; įkeltas pirmiau pradėto.
            $lower = mb_strtolower($file->name);
            $same = collect([...($existing[$lower] ?? []), ...($numbered[$lower] ?? [])])
                ->filter(fn (RawFile $raw) => $raw->bytes_declared === $file->size);
            $match = $same->first(fn (RawFile $raw) => $raw->uploaded_at !== null) ?? $same->first();

            if ($match !== null) {
                $verdicts[] = new RawVerdict(
                    $file,
                    $match->uploaded_at === null ? Verdict::UPLOAD : Verdict::DONE,
                    storedName: $match->original_name,
                    uploading: $match->uploaded_at === null ? $match : null,
                );

                continue;
            }

            $name = $file->name;

            for ($number = 2; isset($existing[mb_strtolower($name)]) || isset($taken[mb_strtolower($name)]); $number++) {
                $candidate = ArchiveNames::numbered($file->name, $number);
                $name = isset($declared[mb_strtolower($candidate)]) ? $name : $candidate;
            }

            $taken[mb_strtolower($name)] = true;
            $verdicts[] = new RawVerdict($file, Verdict::UPLOAD, storedName: $name);
        }

        return $verdicts;
    }

    /**
     * @return string|null kodėl failo nepriimame: „type“, „empty“ arba „size“
     */
    private function refusal(DeclaredFile $file): ?string
    {
        $limit = match (true) {
            in_array($file->extension(), (array) config('ftdsk.raw.extensions'), true) => (int) config('ftdsk.raw.file_bytes'),
            in_array($file->extension(), (array) config('ftdsk.raw.sidecar_extensions'), true) => (int) config('ftdsk.raw.sidecar_bytes'),
            default => null,
        };

        return match (true) {
            $limit === null => 'type',
            $file->size === 0 => 'empty',
            $file->size > $limit => 'size',
            default => null,
        };
    }

    /**
     * Gyvi albumo RAW pagal vardą mažosiomis raidėmis, ir numeruoti – dar ir pagal vardą be numerio.
     * Žemėlapiai, nes aplanke būna tūkstančiai failų.
     *
     * @return array{array<string, list<RawFile>>, array<string, list<RawFile>>}
     */
    private function index(Album $album): array
    {
        $byName = $byBase = [];

        foreach ($album->rawFiles()->whereNull('deleted_at')->get() as $raw) {
            $lower = mb_strtolower($raw->original_name);
            $byName[$lower][] = $raw;
            // Atvirkščiai ArchiveNames::numbered: „ (n)“ prieš plėtinį.
            $base = (string) preg_replace('/ \(\d+\)(?=\.[^.\/]*$)/u', '', $lower);

            if ($base !== $lower) {
                $byBase[$base][] = $raw;
            }
        }

        return [$byName, $byBase];
    }

    /**
     * @param  list<RawVerdict>  $verdicts
     */
    private function newBytes(array $verdicts): int
    {
        return array_sum(array_map(
            fn (RawVerdict $verdict) => $verdict->status === Verdict::UPLOAD && $verdict->uploading === null ? $verdict->file->size : 0,
            $verdicts,
        ));
    }
}
