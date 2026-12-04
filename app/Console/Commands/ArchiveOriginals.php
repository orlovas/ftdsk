<?php

namespace App\Console\Commands;

use App\Alerts\SecondCopyMonitor;
use App\Jobs\ArchiveOriginal;
use App\Services\ArchiveProblems;
use Illuminate\Console\Command;

/**
 * Pastato kopijavimo užduotis „Paruošta“ nuotraukoms, kurios dar neturi antros kopijos (D-110, D-167). Saugu kartoti:
 * gyvos užduoties antra nestatoma (ShouldBeUnique), o kopijuoti jau nukopijuotą nereikia. Pagal tvarkaraštį kas 15 min.
 * (routes/console.php, tik su ARCHIVE_COPY_ENABLED=true); rankiniu būdu veikia visada.
 *
 * Išvestis rodo atsilikimą: kiek nuotraukų laukia kopijos, kiek jų laikinai sustabdyta dėl klaidos ir nuo kada seniausia
 * laukia. Perspėjimas, kad nuotrauka per ilgai be kopijos, – ftdsk:check-second-copy (6c, D-036); „nuo kada“ abi komandos skaičiuoja vienodai.
 */
class ArchiveOriginals extends Command
{
    protected $signature = 'ftdsk:archive-originals
        {--album= : tik šio albumo nuotraukos (albumo id)}
        {--limit= : daugiausia kiek užduočių pastatyti (numatyta ftdsk.archive.copy.dispatch_batch)}
        {--dry-run : tik parodyti, ką pastatytų; nieko nestatyti}';

    protected $description = 'Pastato originalų kopijavimo į antrą saugyklą užduotis';

    public function handle(ArchiveProblems $problems, SecondCopyMonitor $monitor): int
    {
        $album = $this->option('album');
        $limit = $this->option('limit') ?? config('ftdsk.archive.copy.dispatch_batch');

        if (! is_numeric($limit) || (int) $limit < 1) {
            $this->error('--limit must be a positive number.');

            return self::FAILURE;
        }

        $limit = (int) $limit;
        $dryRun = (bool) $this->option('dry-run');

        // Tas pats „laukia kopijos“ kaip perspėjime (Photo::awaitingSecondCopy); čia dar tik su žinoma SHA-256.
        $pending = $monitor->waiting(is_string($album) ? $album : null)->whereNotNull('sha256');

        $total = (clone $pending)->count();
        $oldest = $monitor->oldestReadySince($pending);

        $this->line('pending: '.$total);
        $this->line('oldest waiting since: '.($oldest?->toDateTimeString() ?? '-'));

        if (! $dryRun && $problems->breakerOpen()) {
            // Antra saugykla neatsakė visai neseniai: nauji bandymai tik palikų nebaigtus *.part failus.
            $this->warn('archive store unavailable, nothing queued');

            return self::SUCCESS;
        }

        $queued = 0;
        $paused = 0;

        // Pagal id (ULID: nuo seniausių). chunkById, kaip ProcessPending: aibė mažėja, kai darbuotojai deda archived_at,
        // o puslapiavimas pagal poslinkį praleistų eilutes. „queued“ – bandymų pastatyti skaičius: gyvos užduoties antra
        // nestatoma (ShouldBeUnique), kaip ir ProcessPending.
        (clone $pending)->chunkById(200, function ($photos) use ($problems, $dryRun, $limit, &$queued, &$paused): bool {
            foreach ($photos as $photo) {
                if ($problems->paused($photo->id)) {
                    $paused++;

                    continue;
                }

                if ($queued >= $limit) {
                    return false;
                }

                if (! $dryRun) {
                    ArchiveOriginal::dispatch($photo->id);
                }

                $queued++;
            }

            return true;
        });

        $this->line('paused after an error: '.$paused);
        $this->line(($dryRun ? 'would queue: ' : 'queued: ').$queued);

        return self::SUCCESS;
    }
}
