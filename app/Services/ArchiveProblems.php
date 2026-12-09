<?php

namespace App\Services;

use App\Storage\ArchiveMismatch;
use App\Storage\OriginalMismatch;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kopijavimo problemos žymos (D-171: nauji stulpeliai nededami, būsena – talpykloje).
 *
 * Nuotrauka su žyma tam tikrą laiką nestatoma į eilę iš naujo: tikra klaida (kitoks turinys) pati nepranyksta, o
 * kiekvienas bandymas palieka nebaigtą *.part failą dėžėje. Žyma nieko nekeičia nuotraukoje: archived_at lieka tuščias,
 * todėl ją pamatys ir 6c perspėjimas „nuotrauka per ilgai be kopijos“ (D-036). Talpyklos praradimas (iš naujo paleistas
 * talpyklos serveris) reiškia tik tai, kad nuotrauka bus bandoma anksčiau.
 *
 * Kontrolinės sumos neatitikimai (ArchiveMismatch, OriginalMismatch) dar įrašomi į sąrašą: talpykla negali išvardyti
 * raktų, o 6c perspėjimas (D-172) turi žinoti, kurios nuotraukos jų turi. Sąrašas negalioja pagal laiką, kaip 6 val.
 * pauzė: iš jo nuotrauka išimama tik tada, kai perspėjimų tikrintojas (6c) mato, kad ji nebelaukia kopijos (kopija padaryta,
 * nuotrauka ištrinta). Ar kas nors apie tai pranešta, sąraše nesaugoma.
 *
 * Neprieinama saugykla yra ne problema, o sutrikimas: jam skirtas jungiklis (Breaker), kuris sustabdo visus bandymus.
 */
final class ArchiveProblems
{
    private const BREAKER_KEY = 'archive-store-down';

    private const MISMATCH_INDEX = 'archive-copy-mismatches';

    private const MISMATCH_LOCK = 'archive-copy-mismatches-lock';

    /**
     * Klaidų klasės, kurios reiškia „kopija ar originalas kitoks nei duomenų bazėje“ (D-172).
     */
    public const MISMATCHES = [ArchiveMismatch::class, OriginalMismatch::class];

    public function record(string $photoId, string $reason, string $detail): void
    {
        Cache::put(self::key($photoId), ['reason' => $reason, 'at' => now()->toIso8601String()], (int) config('ftdsk.archive.copy.problem_pause_seconds'));

        Log::error('Original copy failed, photo paused.', ['photo' => $photoId, 'reason' => $reason, 'detail' => $detail]);

        if (in_array($reason, self::MISMATCHES, true)) {
            $this->changeMismatches(function (array $index) use ($photoId, $reason): array {
                $index[$photoId] = ['reason' => $reason, 'at' => now()->toIso8601String()];

                return $index;
            });
        }
    }

    /**
     * @return array<string, array{reason: string, at: string}> nuotraukos id => kada ir kokia klaida paskutinį kartą
     */
    public function mismatches(): array
    {
        $index = Cache::get(self::MISMATCH_INDEX);

        return is_array($index) ? $index : [];
    }

    /**
     * @param  list<string>  $photoIds
     */
    public function forgetMismatches(array $photoIds): void
    {
        if ($photoIds === []) {
            return;
        }

        $this->changeMismatches(fn (array $index): array => array_diff_key($index, array_flip($photoIds)));
    }

    public function paused(string $photoId): bool
    {
        return Cache::has(self::key($photoId));
    }

    /**
     * @return array{reason: string, at: string}|null
     */
    public function of(string $photoId): ?array
    {
        $problem = Cache::get(self::key($photoId));

        if (! is_array($problem) || ! is_string($problem['reason'] ?? null) || ! is_string($problem['at'] ?? null)) {
            return null;
        }

        return ['reason' => $problem['reason'], 'at' => $problem['at']];
    }

    public function openBreaker(): void
    {
        Cache::put(self::BREAKER_KEY, now()->toIso8601String(), (int) config('ftdsk.archive.copy.breaker_seconds'));
    }

    public function breakerOpen(): bool
    {
        return Cache::has(self::BREAKER_KEY);
    }

    /**
     * Sąrašas keičiamas po užraktu: kopijuoja iki 4 darbuotojų vienu metu, o skaityti ir rašyti sąrašą be užrakto
     * reiškia prarasti vienos nuotraukos įrašą. Užrakto negavus nieko nemetama (tai vyksta iš failed()): pati problema
     * jau užrašyta, o nuotrauka vis tiek tampa „per ilgai be kopijos“ ir pateks į kitą perspėjimą.
     *
     * @param  callable(array<string, array{reason: string, at: string}>): array<string, array{reason: string, at: string}>  $change
     */
    private function changeMismatches(callable $change): void
    {
        try {
            Cache::lock(self::MISMATCH_LOCK, (int) config('ftdsk.alerts.second_copy.mismatch_lock_seconds'))->block((int) config('ftdsk.alerts.second_copy.mismatch_lock_wait_seconds'), function () use ($change): void {
                Cache::forever(self::MISMATCH_INDEX, $change($this->mismatches()));
            });
        } catch (LockTimeoutException $exception) {
            Log::error('Mismatch list not updated: lock timeout.', ['error' => $exception->getMessage()]);
        }
    }

    private static function key(string $photoId): string
    {
        return 'archive-copy-problem:'.$photoId;
    }
}
