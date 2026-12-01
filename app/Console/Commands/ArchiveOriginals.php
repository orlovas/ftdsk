<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\ArchiveOriginal;
use App\Models\Photo;
use App\Services\ArchiveProblems;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pastato kopijavimo užduotis „Paruošta“ nuotraukoms, kurios dar neturi antros kopijos (D-110, D-167). Saugu kartoti:
 * gyvos užduoties antra nestatoma (ShouldBeUnique), o kopijuoti jau nukopijuotą nereikia. Pagal tvarkaraštį kas 15 min.
 * (routes/console.php, tik su ARCHIVE_COPY_ENABLED=true); rankiniu būdu veikia visada.
 *
 * Išvestis rodo atsilikimą: kiek nuotraukų laukia kopijos, kiek jų laikinai sustabdyta dėl klaidos ir nuo kada seniausia
 * laukia. Perspėjimas, kad nuotrauka per ilgai be kopijos, – PR 6c (D-036).
 */
class ArchiveOriginals extends Command
{
    protected $signature = 'ftdsk:archive-originals
        {--album= : tik šio albumo nuotraukos (albumo id)}
        {--limit= : daugiausia kiek užduočių pastatyti (numatyta ftdsk.archive.copy.dispatch_batch)}
        {--dry-run : tik parodyti, ką pastatytų; nieko nestatyti}';

    protected $description = 'Pastato originalų kopijavimo į antrą saugyklą užduotis';

    public function handle(ArchiveProblems $problems): int
    {
        $album = $this->option('album');
        $limit = max(1, (int) ($this->option('limit') ?? config('ftdsk.archive.copy.dispatch_batch')));
        $dryRun = (bool) $this->option('dry-run');

        $pending = Photo::query()
            ->where('status', PhotoStatus::Ready)
            ->whereNull('deleted_at')
            ->whereNull('archived_at')
            ->whereNotNull('sha256')
            ->when(is_string($album) && $album !== '', fn (Builder $query) => $query->where('album_id', $album));

        $total = (clone $pending)->count();
        $oldest = (clone $pending)->min('updated_at');

        $this->line('pending: '.$total);
        $this->line('oldest waiting since: '.($oldest ?? '-'));

        if (! $dryRun && $problems->breakerOpen()) {
            // Antra saugykla neatsakė visai neseniai: nauji bandymai tik palikų nebaigtus *.part failus.
            $this->warn('archive store unavailable, nothing queued');

            return self::SUCCESS;
        }

        $queued = 0;
        $paused = 0;

        (clone $pending)->orderBy('updated_at')->orderBy('id')->each(function (Photo $photo) use ($problems, $dryRun, $limit, &$queued, &$paused): bool {
            if ($problems->paused($photo->id)) {
                $paused++;

                return true;
            }

            if ($queued >= $limit) {
                return false;
            }

            if (! $dryRun) {
                ArchiveOriginal::dispatch($photo->id);
            }

            $queued++;

            return true;
        }, 200);

        $this->line('paused after an error: '.$paused);
        $this->line(($dryRun ? 'would queue: ' : 'queued: ').$queued);

        return self::SUCCESS;
    }
}
