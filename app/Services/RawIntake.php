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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * RAW įkėlimo pradžia (D-352, D-353): kuriuos failus priimti, ar telpa į RAW limitą, ir pasirašytos nuorodos porcijomis.
 * Tas pats vardas ir dydis – tas pats failas; vardas tas pats, o dydis kitas – „[2]“ (dviejų kamerų numeriai sutampa).
 */
final class RawIntake
{
    private const NAME_LENGTH = 500;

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
     * Pirma RAW, paskui .xmp: jis turi gauti tą patį numerį kaip jo RAW.
     *
     * @param  list<DeclaredFile>  $files
     * @return list<RawVerdict>
     */
    private function verdicts(Album $album, array $files): array
    {
        [$existing, $numbered] = $this->index($album);
        $declared = array_fill_keys(array_map(fn (DeclaredFile $file) => mb_strtolower($file->name), $files), true);
        $order = array_keys($files);
        usort($order, fn (int $a, int $b) => [$this->isSidecar($files[$a]), $a] <=> [$this->isSidecar($files[$b]), $b]);
        /** @var array<string, true> $taken Šios porcijos naujai duoti vardai. */
        $taken = [];
        /** @var array<string, true> $used Eilutės, jau priskirtos kitam porcijos failui. */
        $used = [];
        /** @var array<string, int> $renamed RAW, gavusio numerį, vardas ir vardas be plėtinio → numeris. */
        $renamed = [];
        $verdicts = [];

        foreach ($order as $index) {
            $file = $files[$index];
            $reason = $this->refusal($file);

            if ($reason !== null) {
                $verdicts[$index] = new RawVerdict($file, Verdict::REJECTED, $reason);

                continue;
            }

            $wanted = $this->isSidecar($file) ? $this->paired($file->name, $renamed) : $file->name;
            $lower = mb_strtolower($wanted);
            $match = $this->match($file->size, $existing[$lower] ?? [], $numbered[$lower] ?? [], $declared, $used);

            if ($match !== null) {
                $used[$match->id] = true;
                $verdicts[$index] = new RawVerdict(
                    $file,
                    $match->uploaded_at === null ? Verdict::UPLOAD : Verdict::DONE,
                    storedName: $match->original_name,
                    uploading: $match->uploaded_at === null ? $match : null,
                );
                $this->remember($renamed, $file, $match->original_name);

                continue;
            }

            $name = $wanted;

            for ($number = 2; isset($existing[mb_strtolower($name)]) || isset($taken[mb_strtolower($name)]); $number++) {
                $candidate = $this->numberedName($file->name, $number);
                $name = isset($declared[mb_strtolower($candidate)]) ? $name : $candidate;
            }

            $taken[mb_strtolower($name)] = true;
            $verdicts[$index] = new RawVerdict($file, Verdict::UPLOAD, storedName: $name);
            $this->remember($renamed, $file, $name);
        }

        ksort($verdicts);

        return array_values($verdicts);
    }

    /**
     * Tas pats failas: to paties vardo ir dydžio. Numeruotas variantas („IMG [2].CR3“) tinka tik tada, kai pats vardas
     * jau užimtas kito dydžio failo – tik tada numerį galėjome duoti mes. Įkeltas pirmiau pradėto.
     *
     * @param  list<RawFile>  $named
     * @param  list<RawFile>  $variants
     * @param  array<string, true>  $declared
     * @param  array<string, true>  $used
     */
    private function match(int $size, array $named, array $variants, array $declared, array $used): ?RawFile
    {
        $fits = fn (RawFile $raw): bool => $raw->bytes_declared === $size && ! isset($used[$raw->id]);
        $same = array_values(array_filter($named, $fits));

        if ($same === [] && $named !== []) {
            $same = array_values(array_filter(
                $variants,
                fn (RawFile $raw): bool => $fits($raw) && ! isset($declared[mb_strtolower($raw->original_name)]),
            ));
        }

        foreach ($same as $raw) {
            if ($raw->uploaded_at !== null) {
                return $raw;
            }
        }

        return $same[0] ?? null;
    }

    /** „IMG.CR3“, 2 → „IMG [2].CR3“. Laužtiniai skliaustai: „(2)“ sistemos deda pačios, ir vardai susimaišytų. */
    private function numberedName(string $name, int $number): string
    {
        return (string) preg_replace('/(\.[^.\/]*)$/u', ' ['.$number.']$1', $name);
    }

    /**
     * @param  array<string, int>  $renamed
     */
    private function remember(array &$renamed, DeclaredFile $file, string $storedName): void
    {
        if (! $this->isSidecar($file) && preg_match('/ \[(\d+)\]\.[^.\/]*$/u', $storedName, $found) === 1) {
            $renamed[mb_strtolower($file->name)] = (int) $found[1];
            $renamed[mb_strtolower((string) preg_replace('/\.[^.\/]*$/u', '', $file->name))] = (int) $found[1];
        }
    }

    /**
     * Vardas, kurio .xmp turi laikytis: „IMG.xmp“ ar „IMG.CR3.xmp“ su tuo pačiu numeriu kaip jų RAW.
     *
     * @param  array<string, int>  $renamed
     */
    private function paired(string $name, array $renamed): string
    {
        $stem = (string) preg_replace('/\.[^.\/]*$/u', '', $name);
        $number = $renamed[mb_strtolower($stem)] ?? null;

        if ($number === null) {
            return $name;
        }

        // „IMG.CR3.xmp“: numeris dedamas prie „IMG“, o ne prie „IMG.CR3“.
        $full = preg_match('/\.('.implode('|', (array) config('ftdsk.raw.extensions')).')$/iu', $stem) === 1;

        return $full ? $this->numberedName($stem, $number).substr($name, strlen($stem)) : $this->numberedName($name, $number);
    }

    private function isSidecar(DeclaredFile $file): bool
    {
        return in_array($file->extension(), (array) config('ftdsk.raw.sidecar_extensions'), true);
    }

    /**
     * @return string|null kodėl failo nepriimame: „name“, „type“, „empty“ arba „size“
     */
    private function refusal(DeclaredFile $file): ?string
    {
        $limit = match (true) {
            in_array($file->extension(), (array) config('ftdsk.raw.extensions'), true) => (int) config('ftdsk.raw.file_bytes'),
            in_array($file->extension(), (array) config('ftdsk.raw.sidecar_extensions'), true) => (int) config('ftdsk.raw.sidecar_bytes'),
            default => null,
        };

        return match (true) {
            // Kad tilptų numeris: stulpelyje 512 ženklų.
            mb_strlen($file->name) > self::NAME_LENGTH => 'name',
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
            // Atvirkščiai numberedName: „ [n]“ prieš plėtinį („IMG [2].CR3.xmp“ – prieš abu).
            $base = (string) preg_replace('/ \[\d+\](?=(\.[^.\/]*){1,2}$)/u', '', $lower);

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
