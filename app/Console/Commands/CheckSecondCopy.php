<?php

namespace App\Console\Commands;

use App\Alerts\SecondCopyMonitor;
use Illuminate\Console\Command;

/**
 * Antros kopijos būklė ir perspėjimai (D-036, D-172; 6c). Išvestyje – tie patys skaičiai, kurie patenka į perspėjimą.
 * Pagal tvarkaraštį kas 15 min. (routes/console.php, tik su ARCHIVE_COPY_ENABLED=true). Rankiniu būdu skaičius parodo
 * visada, bet žinutę siunčia tik su ARCHIVE_COPY_ENABLED=true, be --album ir be --dry-run: vietinis .env gali rodyti į
 * tikrus tiekėjus ir tikrą čatą.
 */
class CheckSecondCopy extends Command
{
    protected $signature = 'ftdsk:check-second-copy
        {--album= : tik šio albumo skaičiai (albumo id); nieko nesiunčiama}
        {--dry-run : tik parodyti skaičius; nieko nesiųsti}';

    protected $description = 'Parodo antros kopijos būklę ir, jei reikia, išsiunčia perspėjimą operatoriui';

    public function handle(SecondCopyMonitor $monitor): int
    {
        $album = $this->option('album');
        $albumId = is_string($album) && $album !== '' ? $album : null;
        $scoped = $albumId !== null;

        $snapshot = $monitor->snapshot($albumId);

        $this->line('waiting for a second copy: '.$snapshot->pending);
        $this->line('waiting longer than '.$snapshot->staleAfterMinutes.' min: '.$snapshot->stale);
        $this->line('oldest ready since: '.($snapshot->oldestReadySince?->toDateTimeString() ?? '-'));
        $this->line('checksum mismatches: '.count($snapshot->mismatches));

        foreach ($snapshot->mismatches as $photoId => $problem) {
            $this->line('  '.$photoId.' '.class_basename($problem['reason']).' '.$problem['at']);
        }

        $this->line('archive store: '.($snapshot->storeUnreachable ? 'did not answer recently' : 'no recent connection failure'));

        if (! (bool) config('ftdsk.archive.copy.enabled')) {
            $this->warn('copying is off (ARCHIVE_COPY_ENABLED=false), nothing sent');

            return self::SUCCESS;
        }

        if ($scoped || (bool) $this->option('dry-run')) {
            $this->line('nothing sent ('.($scoped ? '--album' : '--dry-run').')');

            return self::SUCCESS;
        }

        if (app()->isProduction() && config('ftdsk.alerts.driver') === 'log') {
            // Kopijavimas įjungtas, bet perspėjimai niekur neišeina: sėkmingas „sent“ čia reikštų tik įrašą žurnale.
            $this->warn('alerts go to the log only (ALERTS_DRIVER=log), nobody will be notified');
        }

        $result = $monitor->check();

        $this->line('stale alert: '.$result['stale']);
        $this->line('mismatch alert: '.$result['mismatch']);

        return in_array('failed', $result, true) ? self::FAILURE : self::SUCCESS;
    }
}
