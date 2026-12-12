<?php

namespace App\Jobs;

use App\Models\RawFile;
use App\Services\RawTransitions;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Uploads\RawSignature;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * RAW objektą perskaito vieną kartą: formato antraštė ir SHA-256. Eilė – paskutinė (processing.backfill_queue), todėl
 * nuotraukų apdorojimo nestabdo. Failo turinys nei laikomas atmintyje, nei rašomas į diską.
 */
class VerifyRawFile implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const CHUNK_BYTES = 1024 * 1024;

    private const RETRY_SECONDS = 300;

    /** Po tiek bandymų atidedama šlavėjui: eilutė lieka be sha256, ir jis užduotį pastatys iš naujo. */
    public int $tries = 5;

    /** Mažiau už eilės retry_after (300 s), kad ta pati užduotis nebūtų atiduota antrą kartą. */
    public int $timeout = 240;

    /** Ilgiau už šlavėjo valandą: atsiliekanti eilė negauna tos pačios užduoties antrą kartą. */
    public int $uniqueFor = 6 * 3600;

    public function __construct(public readonly string $rawId)
    {
        $this->onQueue((string) config('ftdsk.processing.backfill_queue'));
    }

    public function uniqueId(): string
    {
        return $this->rawId;
    }

    public function handle(OriginalStore $originals, RawTransitions $transitions): void
    {
        $raw = RawFile::query()->whereNull('deleted_at')->whereNotNull('uploaded_at')->whereNull('sha256')->find($this->rawId);

        if ($raw === null) {
            return;
        }

        try {
            $stream = $originals->read($raw->original_key);
        } catch (OriginalStoreUnavailable $e) {
            Log::warning('Storage unavailable, RAW verification postponed.', ['raw' => $raw->id, 'error' => $e->getMessage()]);
            $this->release(self::RETRY_SECONDS);

            return;
        } catch (RuntimeException $e) {
            // Objekto nėra ar nėra teisės skaityti: priimtas failas dingo. Kartoti iškart nėra prasmės; kol neišspręsta,
            // šlavėjas užduotį stato iš naujo ir klaida kartojasi žurnale.
            Log::error('A stored RAW file cannot be read.', ['raw' => $raw->id, 'error' => $e->getMessage()]);

            return;
        }

        $hash = hash_init('sha256');
        $head = '';
        $bytes = 0;

        while (! feof($stream)) {
            $chunk = fread($stream, self::CHUNK_BYTES);

            if ($chunk === false) {
                break;
            }

            $head .= substr($chunk, 0, RawSignature::HEAD_BYTES - strlen($head));
            $bytes += strlen($chunk);
            hash_update($hash, $chunk);
        }

        fclose($stream);

        // Nutrūkęs skaitymas – ne failo klaida: nieko nekeičiama, bandoma vėliau.
        if ($bytes !== $raw->bytes) {
            Log::warning('RAW read was cut short.', ['raw' => $raw->id, 'expected' => $raw->bytes, 'read' => $bytes]);
            $this->release(self::RETRY_SECONDS);

            return;
        }

        $sha256 = hash_final($hash);

        if (RawSignature::matches(strtolower(pathinfo($raw->original_name, PATHINFO_EXTENSION)), $head)) {
            $transitions->markVerified($raw, $sha256);
        } else {
            $transitions->reject($raw, $sha256);
        }
    }
}
