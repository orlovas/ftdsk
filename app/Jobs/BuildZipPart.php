<?php

namespace App\Jobs;

use App\Models\Album;
use App\Models\ZipPart;
use App\Zip\ZipPartBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Vienos ZIP dalies sudarymas. Eilės jungtis „zip“ (config/queue.php) su savo retry_after, darbuotojas vienas
 * (compose paslauga „zip-worker“). Skaičiai – config/ftdsk.php, zip.build.
 *
 * Bet kuri išimtis (neprieinama saugykla ar kita) kartojama iki „tries“ ribos. Išnaudojus bandymus dalis lieka
 * „building“, bet ftdsk:reconcile-zips jos kurį laiką nestato: kitaip sugedusi dalis būtų siunčiama be perstojo.
 */
class BuildZipPart implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const CONNECTION = 'zip';

    public int $tries;

    public int $timeout;

    public int $uniqueFor;

    /** Viršijus laiką kartoti iškart nebėra prasmės: dalis palaukia kaip po paskutinio bandymo. */
    public bool $failOnTimeout = true;

    public function __construct(public readonly string $partId)
    {
        $this->tries = (int) config('ftdsk.zip.build.tries');
        $this->timeout = (int) config('ftdsk.zip.build.timeout_seconds');
        $this->uniqueFor = (int) config('ftdsk.zip.build.unique_for_seconds');
        $this->onConnection(self::CONNECTION);
    }

    /**
     * Ar dalis neseniai išnaudojo visus bandymus.
     */
    public static function paused(string $partId): bool
    {
        return Cache::has(self::pauseKey($partId));
    }

    public function uniqueId(): string
    {
        return $this->partId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_values((array) config('ftdsk.zip.build.retry_pauses_seconds'));
    }

    public function handle(ZipPartBuilder $builder): void
    {
        $part = ZipPart::query()->find($this->partId);

        // Pauzė tikrinama ir čia: eilėje gali būti antra tos pačios dalies užduotis, pastatyta pasibaigus unikalumui.
        if ($part === null || self::paused($part->id)) {
            return;
        }

        // Kol užduotis laukė eilėje, galėjo prasidėti naujas įkėlimas: sudaryta dalis netrukus pasentų. Albumui
        // nurimus ją vėl pastatys sulyginimas. Tik pirmą bandymą: praleistas vėlesnis baigtųsi „sėkme“, ir bandymų
        // skaičiavimas prasidėtų iš naujo.
        if ($this->attempts() === 1 && ! Album::query()->whereKey($part->album_id)->settled()->exists()) {
            return;
        }

        $builder->build($part);
    }

    public function failed(Throwable $exception): void
    {
        Cache::put(self::pauseKey($this->partId), true, (int) config('ftdsk.zip.build.pause_after_failure_seconds'));

        Log::error('ZIP part build failed, paused.', ['part' => $this->partId, 'exception' => $exception]);
    }

    private static function pauseKey(string $partId): string
    {
        return 'zip-build-paused:'.$partId;
    }
}
