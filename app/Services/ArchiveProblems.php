<?php

namespace App\Services;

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
 * Neprieinama saugykla yra ne problema, o sutrikimas: jam skirtas jungiklis (Breaker), kuris sustabdo visus bandymus.
 */
final class ArchiveProblems
{
    private const BREAKER_KEY = 'archive-store-down';

    public function record(string $photoId, string $reason, string $detail): void
    {
        Cache::put(self::key($photoId), ['reason' => $reason, 'at' => now()->toIso8601String()], (int) config('ftdsk.archive.copy.problem_pause_seconds'));

        Log::error('Original copy failed, photo paused.', ['photo' => $photoId, 'reason' => $reason, 'detail' => $detail]);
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

        return is_array($problem) ? $problem : null;
    }

    public function openBreaker(): void
    {
        Cache::put(self::BREAKER_KEY, now()->toIso8601String(), (int) config('ftdsk.archive.copy.breaker_seconds'));
    }

    public function breakerOpen(): bool
    {
        return Cache::has(self::BREAKER_KEY);
    }

    private static function key(string $photoId): string
    {
        return 'archive-copy-problem:'.$photoId;
    }
}
