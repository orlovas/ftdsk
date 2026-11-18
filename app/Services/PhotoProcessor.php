<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Photo;
use App\Processing\PreviewRenderer;
use App\Processing\ProcessingResult;
use App\Processing\Signature;
use App\Processing\StoredPreview;
use App\Storage\OriginalStore;
use App\Storage\OriginalStoreUnavailable;
use App\Storage\PreviewStore;
use RuntimeException;
use UnexpectedValueException;

/**
 * Nuotraukos apdorojimas (D-029, D-043): originalas skaitomas vieną kartą – kartu skaičiuojami CRC32 ir SHA-256 –
 * tikrinamas parašas, daromi variantai, jie įrašomi į PreviewStore ir tik tada nuotrauka tampa „ready“.
 *
 * Originalas saugykloje nekeičiamas: OriginalStore rašymo neturi. Į diską jis nukopijuojamas tik laikinai, kol
 * libvips dekoduoja. Laikinas failas sukuriamas tmpfile(): jį pašalina pats PHP uždarius rankenėlę, todėl kode nėra
 * jokio failų trynimo. Jei procesą nutraukia SIGKILL (laiko riba, OOM), PHP failo pašalinti nespėja ir jis lieka
 * konteinerio /tmp, kol konteineris perkuriamas; originalo ten nėra, tik laikina kopija.
 */
final class PhotoProcessor
{
    private const CHUNK_BYTES = 1024 * 1024;

    public function __construct(
        private readonly OriginalStore $originals,
        private readonly PreviewStore $previews,
        private readonly PreviewRenderer $renderer,
        private readonly PhotoTransitions $transitions,
    ) {}

    /**
     * Klaidos (saugykla, dekoduotojas) metamos į išorę: užduotis kartojama, o po paskutinio bandymo nuotrauka
     * tampa „failed“. Ne JPEG/HEIC/PNG/TIFF failas klaida nėra, jis tiesiog „rejected“.
     */
    public function process(Photo $photo): void
    {
        if ($photo->status !== PhotoStatus::Processing || $photo->deleted_at !== null) {
            return;
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            throw new RuntimeException('Cannot create a temporary file.');
        }

        $path = stream_get_meta_data($temporary)['uri'];

        try {
            [$crc32, $sha256, $bytes] = $this->download($photo, $temporary);

            if ($bytes !== $photo->bytes) {
                // Objektas po patikrinimo pasikeitė (pasirašyta nuoroda dar galiojo): su tokiu failu dirbti negalima.
                throw new UnexpectedValueException(sprintf('The object has %d bytes, %d were accepted.', $bytes, (int) $photo->bytes));
            }

            if (Signature::detect((string) file_get_contents($path, false, null, 0, Signature::HEAD_BYTES)) === null) {
                $this->transitions->reject($photo, 'unknown file signature');

                return;
            }

            $rendered = $this->renderer->render($path);

            $stored = [];

            foreach ($rendered->previews as $preview) {
                $key = Photo::previewKey(
                    $photo->album_id,
                    $photo->id,
                    $preview->variant,
                    substr(hash('sha256', $preview->contents), 0, 16),
                    $preview->extension,
                );

                $this->previews->put($key, $preview->contents, $preview->contentType);
                $stored[] = new StoredPreview($preview->variant, $key, strlen($preview->contents));
            }

            $this->transitions->markReady($photo, new ProcessingResult(
                $crc32,
                $sha256,
                $rendered->width,
                $rendered->height,
                $rendered->avgColor,
                $stored,
            ));
        } finally {
            fclose($temporary);
        }
    }

    /**
     * Vienas skaitymas: tas pats srautas keliauja į laikiną failą ir į abi kontrolines sumas.
     *
     * @param  resource  $target  laikino failo rankenėlė; ją uždaro iškvietėjas
     * @return array{string, string, int} CRC32 (8 hex), SHA-256 (64 hex), baitų skaičius
     */
    private function download(Photo $photo, $target): array
    {
        $source = $this->originals->read($photo->original_key);

        $crc32 = hash_init('crc32b');
        $sha256 = hash_init('sha256');
        $bytes = 0;

        try {
            while (! feof($source)) {
                $chunk = fread($source, self::CHUNK_BYTES);

                if ($chunk === false || stream_get_meta_data($source)['timed_out']) {
                    // Nutrūkęs ar per lėtas skaitymas yra saugyklos sutrikimas, ne nuotraukos kaltė: užduotis atidedama.
                    throw new OriginalStoreUnavailable('Reading '.$photo->original_key.' failed or timed out.');
                }

                hash_update($crc32, $chunk);
                hash_update($sha256, $chunk);

                if (fwrite($target, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Writing to the temporary file failed.');
                }

                $bytes += strlen($chunk);
            }

            if (! fflush($target)) {
                throw new RuntimeException('Flushing the temporary file failed.');
            }
        } finally {
            fclose($source);
        }

        return [hash_final($crc32), hash_final($sha256), $bytes];
    }
}
