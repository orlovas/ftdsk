<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Media\MediaRegistry;
use App\Models\Photo;
use App\Processing\ProcessingResult;
use App\Storage\OriginalCopy;
use App\Support\StreamPath;
use RuntimeException;
use UnexpectedValueException;

/**
 * Nuotraukos apdorojimas (D-029, D-043): originalas skaitomas vieną kartą – kartu skaičiuojami CRC32 ir SHA-256 –
 * tikrinamas parašas, daromi variantai, jie įrašomi į PreviewStore ir tik tada nuotrauka tampa „ready“.
 *
 * Originalas saugykloje nekeičiamas: OriginalStore jo perrašyti negali. Į diską jis nukopijuojamas tik laikinai, kol
 * libvips dekoduoja. Laikinas failas sukuriamas tmpfile(): jį pašalina pats PHP uždarius rankenėlę, todėl kode nėra
 * jokio failų trynimo. Jei procesą nutraukia SIGKILL (laiko riba, OOM), PHP failo pašalinti nespėja ir jis lieka
 * konteinerio /tmp, kol konteineris perkuriamas; originalo ten nėra, tik laikina kopija.
 */
final class PhotoProcessor
{
    public function __construct(
        private readonly OriginalCopy $originals,
        private readonly PreviewWriter $writer,
        private readonly MediaRegistry $media,
        private readonly PhotoTransitions $transitions,
    ) {}

    /**
     * Klaidos (saugykla, dekoduotojas) metamos į išorę: užduotis kartojama, o po paskutinio bandymo nuotrauka
     * tampa „failed“. Failas, kurio turinys neatitinka pasirinkto tipo (pvz., ne JPEG/HEIC/PNG/TIFF nuotraukai), klaida nėra, jis tiesiog „rejected“.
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

        try {
            $path = StreamPath::of($temporary);
        } catch (RuntimeException $e) {
            fclose($temporary);

            throw $e;
        }

        try {
            [$crc32, $sha256, $bytes] = $this->originals->copy($photo->original_key, $temporary);

            if ($bytes !== $photo->bytes) {
                // Objektas po patikrinimo pasikeitė (pasirašyta nuoroda dar galiojo): su tokiu failu dirbti negalima.
                throw new UnexpectedValueException(sprintf('The object has %d bytes, %d were accepted.', $bytes, (int) $photo->bytes));
            }

            // Tipas – pagal tai, ką fotografas pasirinko kelti (photos.kind); jo apdorojimas – to tipo klasėje.
            $handler = $this->media->handlerFor($photo->kind);

            if (! $handler->recognises((string) file_get_contents($path, false, null, 0, $handler->headBytes()))) {
                $this->transitions->reject($photo, 'unknown file signature');

                return;
            }

            $rendered = $handler->render($path);

            $stored = $this->writer->store($photo, $rendered->previews);

            $this->transitions->markReady($photo, new ProcessingResult(
                $crc32,
                $sha256,
                $rendered->width,
                $rendered->height,
                $rendered->avgColor,
                $stored,
                $rendered->takenAt,
            ));
        } finally {
            fclose($temporary);
        }
    }
}
