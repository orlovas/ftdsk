<?php

namespace App\Console\Commands;

use App\Storage\ArchiveStore;
use App\Storage\ArchiveStoreUnavailable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Operatoriaus ataskaita: kokie nebaigti *.part failai liko antroje saugykloje (6a). Tik sąrašas: ši komanda nieko
 * netrina. Ištrintų nuotraukų ir senų iškrovų *.part valo TrashPurger; ką daryti su likusiais, nenuspręsta (Q-077).
 * Tvarkaraštyje jos nėra.
 */
class ReportPartialFiles extends Command
{
    protected $signature = 'ftdsk:report-partial-files';

    protected $description = 'Išvardija antroje saugykloje likusius *.part failus (nieko netrina)';

    public function handle(ArchiveStore $archive): int
    {
        try {
            $files = $archive->partialFiles();
        } catch (ArchiveStoreUnavailable $exception) {
            $this->error('storage did not answer, nothing listed');
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($files as $file) {
            $this->line(sprintf(
                '%s  %s bytes  %s',
                $file['path'],
                $file['bytes'] ?? '?',
                // UTC, kaip visi laikai komandų išvestyje: pagal jį matyti, ar failas dar gali būti rašomas.
                $file['modified'] === null ? '?' : Carbon::createFromTimestampUTC($file['modified'])->toDateTimeString(),
            ));
        }

        $this->line('partial files: '.count($files));
        $this->line('total bytes: '.array_sum(array_column($files, 'bytes')));
        $this->line('nothing was deleted');

        return self::SUCCESS;
    }
}
